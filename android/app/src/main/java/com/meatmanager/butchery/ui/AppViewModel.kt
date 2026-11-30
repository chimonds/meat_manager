package com.meatmanager.butchery.ui

import android.app.Application
import android.os.Build
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.meatmanager.butchery.BuildConfig
import com.meatmanager.butchery.data.ApiClient
import com.meatmanager.butchery.data.ApiException
import com.meatmanager.butchery.data.ApiService
import com.meatmanager.butchery.data.LoginRequest
import com.meatmanager.butchery.data.Lookups
import com.meatmanager.butchery.data.SessionStore
import com.meatmanager.butchery.data.User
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

    init {
        viewModelScope.launch {
            val saved = store.load()
            saved.serverUrl?.let { serverUrl = it }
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
            return "The server address must start with http:// or https://"
        }
        connect(cleanUrl, null)
        val device = "${Build.MANUFACTURER} ${Build.MODEL}".trim().take(120)
        val result = ApiClient.call { service!!.login(LoginRequest(email.trim(), password, device)) }
        return result.fold(
            onSuccess = {
                serverUrl = cleanUrl
                token = it.token
                store.signIn(cleanUrl, it.token, it.user)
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
        val api = service ?: return Result.failure(ApiException("Please sign in again.", 401))
        val result = ApiClient.call { api.block() }
        if ((result.exceptionOrNull() as? ApiException)?.status == 401) {
            forget()
        }
        return result
    }

    /** Reloads the signed-in person's permissions and the form lookups. */
    fun refresh() {
        viewModelScope.launch {
            api { me() }.onSuccess {
                store.updateUser(it)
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

    fun setWorkDate(date: LocalDate) {
        if (!date.isAfter(LocalDate.now())) {
            _workDate.value = date
        }
    }
}
