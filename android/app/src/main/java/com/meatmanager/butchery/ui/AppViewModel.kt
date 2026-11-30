package com.meatmanager.butchery.ui

import android.app.Application
import android.graphics.BitmapFactory
import android.os.Build
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.meatmanager.butchery.BuildConfig
import com.meatmanager.butchery.data.ApiClient
import com.meatmanager.butchery.data.ApiException
import com.meatmanager.butchery.data.ApiService
import com.meatmanager.butchery.data.Brand
import com.meatmanager.butchery.data.I18n
import com.meatmanager.butchery.data.LocaleRequest
import com.meatmanager.butchery.data.LoginRequest
import com.meatmanager.butchery.data.Lookups
import com.meatmanager.butchery.data.SessionStore
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.data.t
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch
import java.time.LocalDate

sealed interface Session {
    data object Loading : Session
    data object SignedOut : Session
    data class SignedIn(val user: User) : Session
}

/**
 * State shared by every screen: who is signed in, the lookups the forms use
 * (cold rooms, reps, customers, prices) and the working date.
 */
class AppViewModel(app: Application) : AndroidViewModel(app) {
    private val store = SessionStore(app)
    private var token: String? = null
    private var service: ApiService? = null

    private val _session = MutableStateFlow<Session>(Session.Loading)
    val session: StateFlow<Session> = _session.asStateFlow()

    private val _lookups = MutableStateFlow<Lookups?>(null)
    val lookups: StateFlow<Lookups?> = _lookups.asStateFlow()

    private val _lookupsError = MutableStateFlow<String?>(null)
    val lookupsError: StateFlow<String?> = _lookupsError.asStateFlow()

    /** The day new records are entered for, like the working date at the top of the web page. */
    private val _workDate = MutableStateFlow(LocalDate.now())
    val workDate: StateFlow<LocalDate> = _workDate.asStateFlow()

    var serverUrl: String = BuildConfig.DEFAULT_SERVER_URL
        private set

    /** Email of the last successful sign-in, filled in on the sign-in screen. */
    var lastEmail: String = ""
        private set

    /** Name, description and logo from the web Settings page (the last ones fetched until the server answers). */
    private val _brand = MutableStateFlow(Brand())
    val brand: StateFlow<Brand> = _brand.asStateFlow()
    private val _logo = MutableStateFlow<ImageBitmap?>(null)
    val logo: StateFlow<ImageBitmap?> = _logo.asStateFlow()

    init {
        I18n.init(app)
        viewModelScope.launch {
            val saved = store.load()
            // The account's language once someone has signed in; before that, the one picked on the sign-in screen.
            I18n.use(saved.user?.locale ?: store.language() ?: "en")
            saved.serverUrl?.let { serverUrl = it }
            lastEmail = store.lastEmail().orEmpty()
            I18n.languages.forEach { (code, _) -> I18n.setOverrides(code, store.translations(code)) }
            store.brand().let { (b, bytes) ->
                b?.let { _brand.value = it }
                _logo.value = bytes?.let(::decode)
            }
            loadBrand()
            loadTranslations()
            if (saved.token != null && saved.user != null) {
                connect(serverUrl, saved.token)
                _session.value = Session.SignedIn(saved.user)
                refresh()
            } else {
                _session.value = Session.SignedOut
            }
        }
    }

    private fun connect(url: String, newToken: String?) {
        token = newToken
        service = ApiClient.create(url) { token }
    }

    /** Signs in; returns an error message, or null on success. */
    suspend fun signIn(url: String, email: String, password: String): String? {
        val cleanUrl = url.trim().trimEnd('/')
        if (!cleanUrl.startsWith("http://") && !cleanUrl.startsWith("https://")) {
            return t("The server address must start with http:// or https://")
        }
        connect(cleanUrl, null)
        val device = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(120)
        val result = ApiClient.call { service!!.login(LoginRequest(email.trim(), password, device)) }
        return result.fold(
            onSuccess = {
                serverUrl = cleanUrl
                token = it.token
                store.signIn(cleanUrl, it.token, it.user)
                lastEmail = it.user.email
                I18n.use(it.user.locale)
                _session.value = Session.SignedIn(it.user)
                refresh()
                null
            },
            onFailure = { it.message },
        )
    }

    fun signOut() {
        val api = service
        viewModelScope.launch {
            if (api != null && token != null) {
                ApiClient.call { api.logout() }
            }
            forget()
        }
    }

    private suspend fun forget() {
        store.signOut()
        token = null
        _lookups.value = null
        _session.value = Session.SignedOut
    }

    /**
     * Calls the API. If the server says the token is no longer valid
     * (signed out elsewhere, or the account was switched off), returns to the sign-in screen.
     */
    suspend fun <T> api(block: suspend ApiService.() -> T): Result<T> {
        val api = service ?: return Result.failure(ApiException(t("Please sign in again."), 401))
        val result = ApiClient.call { api.block() }
        if ((result.exceptionOrNull() as? ApiException)?.status == 401) {
            forget()
        }
        return result
    }

    private fun decode(bytes: ByteArray): ImageBitmap? =
        runCatching { BitmapFactory.decodeByteArray(bytes, 0, bytes.size)?.asImageBitmap() }.getOrNull()

    /**
     * Fetches the name, description and logo from the server (public, so it works before sign-in).
     * The logo is downloaded again only when it changed. Failures keep what is shown.
     */
    fun loadBrand(url: String = serverUrl) {
        viewModelScope.launch {
            val api = runCatching { ApiClient.create(url) { null } }.getOrNull() ?: return@launch
            val b = ApiClient.call { api.brand() }.getOrNull() ?: return@launch
            var bytes: ByteArray? = null
            if (b.logo != null) {
                if (b.version == _brand.value.version && _logo.value != null) {
                    bytes = store.brand().second
                } else {
                    bytes = ApiClient.call { api.download(url.trimEnd('/') + b.logo).bytes() }.getOrNull()
                    if (bytes == null) return@launch
                }
            }
            _brand.value = b
            _logo.value = bytes?.let(::decode)
            store.saveBrand(b, bytes)
        }
    }

    /** Fetches wording an administrator changed for the current language (public, works before sign-in). */
    fun loadTranslations(url: String = serverUrl) {
        val code = I18n.locale
        viewModelScope.launch {
            val api = runCatching { ApiClient.create(url) { null } }.getOrNull() ?: return@launch
            ApiClient.call { api.translations(code) }.onSuccess {
                store.saveTranslations(it)
                I18n.setOverrides(code, it.overrides)
            }
        }
    }

    /** Reloads the signed-in person's permissions, the form lookups, the name and logo, and changed wording. */
    fun refresh() {
        loadBrand()
        loadTranslations()
        viewModelScope.launch {
            api { me() }.onSuccess {
                store.updateUser(it)
                val switched = it.locale != I18n.locale
                I18n.use(it.locale)
                if (switched) loadTranslations() // language changed on the web: fetch its changed wording
                _session.value = Session.SignedIn(it)
            }
            api { lookups() }
                .onSuccess {
                    _lookups.value = it
                    _lookupsError.value = null
                }
                .onFailure { _lookupsError.value = it.message }
        }
    }

    /**
     * Changes the language. Signed in, it is saved on the account (so the web page uses it too)
     * and the screens change once the server has it; before sign-in it is kept on this phone.
     * Returns an error message, or null.
     */
    suspend fun chooseLanguage(code: String): String? {
        val current = (session.value as? Session.SignedIn)?.user
        if (current == null) {
            store.setLanguage(code)
            I18n.use(code)
            loadBrand() // the standard description comes in the chosen language
            loadTranslations()
            return null
        }
        return api { setLocale(LocaleRequest(code)) }.fold(
            onSuccess = {
                val updated = current.copy(locale = code)
                store.updateUser(updated)
                I18n.use(code)
                _session.value = Session.SignedIn(updated)
                refresh()
                null
            },
            onFailure = { it.message },
        )
    }

    fun setWorkDate(date: LocalDate) {
        if (!date.isAfter(LocalDate.now())) {
            _workDate.value = date
        }
    }
}
