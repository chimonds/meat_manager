package com.meatmanager.butchery.ui.screens

import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import com.meatmanager.butchery.data.ApiService
import com.meatmanager.butchery.ui.AppViewModel

/** Data fetched for a screen, with its loading and error state and a way to fetch again. */
class Loaded<T>(val data: T?, val loading: Boolean, val error: String?, val reload: () -> Unit)

/** Fetches with [fetch] whenever [key] changes (for example the working date) or [Loaded.reload] is called. */
@Composable
fun <T> rememberLoad(vm: AppViewModel, key: Any?, fetch: suspend ApiService.() -> T): Loaded<T> {
    var data by remember(key) { mutableStateOf<T?>(null) }
    var loading by remember { mutableStateOf(true) }
    var error by remember { mutableStateOf<String?>(null) }
    var tick by remember { mutableIntStateOf(0) }
    LaunchedEffect(key, tick) {
        loading = true
        vm.api(fetch)
            .onSuccess {
                data = it
                error = null
            }
            .onFailure { error = it.message }
        loading = false
    }
    return Loaded(data, loading, error) { tick++ }
}
