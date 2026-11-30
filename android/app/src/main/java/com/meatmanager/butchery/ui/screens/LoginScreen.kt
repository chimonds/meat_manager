package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.systemBarsPadding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardActions
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.focus.FocusRequester
import androidx.compose.ui.focus.focusRequester
import androidx.compose.ui.text.input.ImeAction
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.BrandHeader
import com.meatmanager.butchery.ui.components.LanguagePicker
import com.meatmanager.butchery.ui.components.Message
import kotlinx.coroutines.delay
import kotlinx.coroutines.launch

@Composable
fun LoginScreen(vm: AppViewModel) {
    var server by rememberSaveable { mutableStateOf(vm.serverUrl) }
    // The email of the last successful sign-in stays filled in, so only the password is needed.
    var email by rememberSaveable { mutableStateOf(vm.lastEmail) }
    var password by rememberSaveable { mutableStateOf("") }
    var busy by rememberSaveable { mutableStateOf(false) }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

    fun submit() {
        if (email.isBlank() || password.isEmpty()) {
            error = t("Enter your email and password.")
            return
        }
        busy = true
        error = null
        scope.launch {
            error = vm.signIn(server, email, password)
            busy = false
        }
    }

    val passwordFocus = remember { FocusRequester() }
    LaunchedEffect(Unit) {
        if (email.isNotBlank()) passwordFocus.requestFocus()
    }

    // Show the right name and logo once a server address has been typed.
    LaunchedEffect(server) {
        val url = server.trim().trimEnd('/')
        if (url.startsWith("http://") || url.startsWith("https://")) {
            delay(800)
            vm.loadBrand(url)
        }
    }

    Column(
        Modifier.fillMaxSize().systemBarsPadding().imePadding().verticalScroll(rememberScrollState()).padding(24.dp),
        verticalArrangement = Arrangement.spacedBy(12.dp),
    ) {
        Spacer(Modifier.height(32.dp))
        BrandHeader(vm)
        Text(t("Sign in with the same email and password you use on the web."), style = MaterialTheme.typography.bodyMedium)
        OutlinedTextField(
            value = email, onValueChange = { email = it }, label = { Text(t("Email")) }, singleLine = true,
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Email, imeAction = ImeAction.Next),
            modifier = Modifier.fillMaxWidth(),
        )
        OutlinedTextField(
            value = password, onValueChange = { password = it }, label = { Text(t("Password")) }, singleLine = true,
            visualTransformation = PasswordVisualTransformation(),
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Password, imeAction = ImeAction.Done),
            keyboardActions = KeyboardActions(onDone = { if (!busy) submit() }),
            modifier = Modifier.fillMaxWidth().focusRequester(passwordFocus),
        )
        OutlinedTextField(
            value = server, onValueChange = { server = it }, label = { Text(t("Server address")) }, singleLine = true,
            supportingText = { Text(t("For example http://192.168.1.20:8000")) },
            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Uri),
            modifier = Modifier.fillMaxWidth(),
        )
        Message(error, isError = true)
        Button(onClick = ::submit, enabled = !busy, modifier = Modifier.fillMaxWidth().height(48.dp)) {
            if (busy) CircularProgressIndicator(Modifier.size(20.dp), strokeWidth = 2.dp) else Text(t("Sign in"))
        }
        LanguagePicker(vm, Modifier.padding(top = 12.dp))
    }
}
