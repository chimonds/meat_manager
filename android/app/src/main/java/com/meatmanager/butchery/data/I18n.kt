package com.meatmanager.butchery.data

import android.content.Context
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import kotlinx.serialization.json.JsonObject
import kotlinx.serialization.json.jsonPrimitive
import java.util.Locale

/**
 * The app's language. Translations come from lang/<code>.json in the Laravel project (copied into
 * the app's assets at build time), the same file the web page and the server use, keyed by the
 * English text. English needs no file.
 */
object I18n {
    /** Languages offered, with the name each is shown under (as config/app.php lists them). */
    val languages = listOf("en" to "English", "sw" to "Kiswahili")

    // Compose state: changing the language redraws every screen.
    var locale by mutableStateOf("en")
        private set
    private var dict: Map<String, String> = emptyMap()
    private lateinit var appContext: Context

    /** Wording an administrator changed on the web Translations page, by language; laid over the built-in copy. */
    private val overrides = mutableMapOf<String, Map<String, String>>()

    // Bumped when the changes for the current language arrive, so screens redraw with them.
    private var revision by mutableStateOf(0)

    fun init(context: Context) {
        appContext = context.applicationContext
    }

    fun use(code: String) {
        val wanted = if (languages.any { it.first == code }) code else "en"
        dict = (if (wanted == "en") emptyMap() else load(wanted)) + overrides[wanted].orEmpty()
        locale = wanted
    }

    /** The administrator's changes for a language (from the server, or kept on the phone). */
    fun setOverrides(code: String, changes: Map<String, String>) {
        if (overrides[code] == changes) return
        overrides[code] = changes
        if (code == locale) {
            use(code)
            revision++
        }
    }

    private fun load(code: String): Map<String, String> = runCatching {
        val text = appContext.assets.open("i18n/$code.json").bufferedReader().use { it.readText() }
        ApiClient.json.decodeFromString(JsonObject.serializer(), text).mapValues { it.value.jsonPrimitive.content }
    }.getOrDefault(emptyMap())

    val javaLocale: Locale get() = Locale.forLanguageTag(locale)

    /** Translates [text]; ":name" placeholders are filled from [args], as in Laravel's __(). */
    fun t(text: String, vararg args: Pair<String, Any?>): String {
        locale // read the state so callers recompose when the language changes
        revision // ... or when changed wording arrives
        var out = dict[text] ?: text
        for ((k, v) in args.sortedByDescending { it.first.length }) {
            out = out.replace(":$k", v?.toString() ?: "")
        }
        return out
    }
}

/** Shorthand used by every screen. */
fun t(text: String, vararg args: Pair<String, Any?>): String = I18n.t(text, *args)
