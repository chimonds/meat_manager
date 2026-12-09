package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.Checkbox
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateMapOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.text.style.TextDecoration
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.Stats
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import kotlinx.coroutines.launch

@Composable
fun ChecklistScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    val day = date.format(isoDate)
    val list = rememberLoad(vm, date) { checklist(day) }
    val scope = rememberCoroutineScope()
    // Ticks changed on this phone since the list was loaded (item id → done).
    val local = remember(date, list.data) { mutableStateMapOf<String, Boolean>() }
    var error by remember { mutableStateOf<String?>(null) }
    val canTick = user.canAdd("chk")

    Scaffold(topBar = { AppTopBar(t("Checklist"), back, list.reload) }) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val items = list.data?.items.orEmpty()
            val done = items.count { local[it.id] ?: (it.doneBy != null) }
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                Stats(
                    "$done" to t("Done"),
                    "${items.size - done}" to t("Still to do"),
                    (if (items.isEmpty()) "–" else "${done * 100 / items.size}%") to t("Complete"),
                )
                Message(error, isError = true)
            }
            ListState(list.loading, list.error, items.isEmpty(), t("No checklist items yet. Ask an administrator to add some."), list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(6.dp)) {
                    items.groupBy { it.slot }.forEach { (slot, group) ->
                        item(key = "h-$slot") { Text(t(slot), style = MaterialTheme.typography.titleSmall, modifier = Modifier.padding(top = 8.dp)) }
                        items(group, key = { it.id }) { it ->
                            val checked = local[it.id] ?: (it.doneBy != null)
                            ElevatedCard(Modifier.fillMaxWidth()) {
                                Row(Modifier.padding(end = 12.dp), verticalAlignment = Alignment.CenterVertically) {
                                    Checkbox(checked = checked, enabled = canTick, onCheckedChange = { now ->
                                        local[it.id] = now
                                        error = null
                                        scope.launch {
                                            vm.api { if (now) tick(day, it.id) else untick(day, it.id) }
                                                .onFailure { e ->
                                                    local[it.id] = !now
                                                    error = e.message
                                                }
                                        }
                                    })
                                    Column(Modifier.weight(1f)) {
                                        Text(it.name, textDecoration = if (checked) TextDecoration.LineThrough else null)
                                        if (checked && it.doneBy != null && local[it.id] == null) {
                                            Text(t("Done by :name", "name" to it.doneBy), style = MaterialTheme.typography.bodySmall)
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}
