package com.meatmanager.butchery.ui.components

import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.I18n
import com.meatmanager.butchery.data.t
import com.meatmanager.butchery.ui.AppViewModel
import kotlinx.coroutines.launch

/** A chip per language. Signed in, the choice is saved on the account and applies on the web too. */
@Composable
fun LanguagePicker(vm: AppViewModel, modifier: Modifier = Modifier) {
    val scope = rememberCoroutineScope()
    var busy by remember { mutableStateOf(false) }
    var error by remember { mutableStateOf<String?>(null) }
    Column(modifier, verticalArrangement = Arrangement.spacedBy(4.dp)) {
        Text(t("Language"), style = MaterialTheme.typography.titleSmall)
        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            I18n.languages.forEach { (code, name) ->
                FilterChip(
                    selected = I18n.locale == code,
                    enabled = !busy,
                    onClick = {
                        if (I18n.locale != code) {
                            busy = true
                            error = null
                            scope.launch {
                                error = vm.chooseLanguage(code)
                                busy = false
                            }
                        }
                    },
                    label = { Text(name) },
                )
            }
        }
        Message(error, isError = true)
    }
}
