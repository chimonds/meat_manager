package com.meatmanager.butchery.data

import android.content.Context
import android.util.Base64
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.first

private val Context.dataStore by preferencesDataStore(name = "session")

/** The server address, access token and signed-in person, kept in the app's private storage. */
class SessionStore(private val context: Context) {
    data class Saved(val serverUrl: String?, val token: String?, val user: User?)

    private val serverKey = stringPreferencesKey("server_url")
    private val tokenKey = stringPreferencesKey("token")
    private val userKey = stringPreferencesKey("user")
    private val emailKey = stringPreferencesKey("last_email")
    private val languageKey = stringPreferencesKey("language")
    private val brandKey = stringPreferencesKey("brand")
    private val logoKey = stringPreferencesKey("brand_logo")

    /** Changed wording for a language, kept so it applies before the server answers. */
    suspend fun translations(locale: String): Map<String, String> {
        val text = context.dataStore.data.first()[stringPreferencesKey("translations_$locale")] ?: return emptyMap()
        return runCatching { ApiClient.json.decodeFromString(TranslationOverrides.serializer(), text).overrides }.getOrDefault(emptyMap())
    }

    suspend fun saveTranslations(t: TranslationOverrides) {
        context.dataStore.edit { it[stringPreferencesKey("translations_${t.locale}")] = ApiClient.json.encodeToString(TranslationOverrides.serializer(), t) }
    }

    /** The last name, description and logo fetched, shown until the server can be reached. */
    suspend fun brand(): Pair<Brand?, ByteArray?> {
        val p = context.dataStore.data.first()
        val brand = p[brandKey]?.let { runCatching { ApiClient.json.decodeFromString(Brand.serializer(), it) }.getOrNull() }
        val logo = p[logoKey]?.let { runCatching { Base64.decode(it, Base64.DEFAULT) }.getOrNull() }
        return brand to logo
    }

    suspend fun saveBrand(brand: Brand, logo: ByteArray?) {
        context.dataStore.edit {
            it[brandKey] = ApiClient.json.encodeToString(Brand.serializer(), brand)
            if (logo != null) it[logoKey] = Base64.encodeToString(logo, Base64.NO_WRAP) else it.remove(logoKey)
        }
    }

    /** Language picked on the sign-in screen, used until an account's own choice is known. */
    suspend fun language(): String? = context.dataStore.data.first()[languageKey]

    suspend fun setLanguage(code: String) {
        context.dataStore.edit { it[languageKey] = code }
    }

    suspend fun load(): Saved {
        val p = context.dataStore.data.first()
        val user = p[userKey]?.let { runCatching { ApiClient.json.decodeFromString(User.serializer(), it) }.getOrNull() }
        return Saved(p[serverKey], p[tokenKey], user)
    }

    suspend fun signIn(serverUrl: String, token: String, user: User) {
        context.dataStore.edit {
            it[serverKey] = serverUrl
            it[tokenKey] = token
            it[userKey] = ApiClient.json.encodeToString(User.serializer(), user)
            it[emailKey] = user.email
        }
    }

    /** The email of the last successful sign-in; kept after signing out so only the password is needed next time. */
    suspend fun lastEmail(): String? = context.dataStore.data.first()[emailKey]

    suspend fun updateUser(user: User) {
        context.dataStore.edit { it[userKey] = ApiClient.json.encodeToString(User.serializer(), user) }
    }

    /** Forget the token and person; the server address and the last email are kept for the next sign-in. */
    suspend fun signOut() {
        context.dataStore.edit {
            it.remove(tokenKey)
            it.remove(userKey)
        }
    }
}
