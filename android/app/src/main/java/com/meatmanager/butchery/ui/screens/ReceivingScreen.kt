package com.meatmanager.butchery.ui.screens

import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.ExperimentalLayoutApi
import androidx.compose.foundation.layout.FlowRow
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material3.Button
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SuggestionChip
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateListOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.listSaver
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.runtime.snapshots.SnapshotStateList
import androidx.compose.runtime.toMutableStateList
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.ApiClient
import com.meatmanager.butchery.data.NewDelivery
import com.meatmanager.butchery.data.NewGoat
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.f1
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch
import java.time.LocalDate

private val conditions = listOf("fit" to "Fit to slaughter", "recovering" to "Recovering (hold)", "sick" to "Sick (do not slaughter)")

@Composable
fun ReceivingScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    val lots = rememberLoad(vm, date) { deliveries(date.format(isoDate)) }

    if (adding) {
        BackHandler { adding = false }
        ReceiveForm(vm, date, close = { saved ->
            adding = false
            if (saved) {
                lots.reload()
                vm.refresh()
            }
        })
        return
    }

    Scaffold(
        topBar = { AppTopBar("Receiving", back, lots.reload) },
        floatingActionButton = {
            if (user.canAdd("recv")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text("Receive goats") })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val data = lots.data.orEmpty()
            ListState(lots.loading, lots.error, data.isEmpty(), "No deliveries on this day.", lots.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(data, key = { it.id }) { lot ->
                        RecordCard(
                            title = "${lot.code} · ${lot.supplier}",
                            subtitle = "${lot.count} goats · ${f1(lot.liveKg)} kg live · cost ${fm(lot.cost)} · by ${lot.by}",
                            trailing = "${lot.count}",
                        )
                    }
                }
            }
        }
    }
}

private val goatListSaver = listSaver<SnapshotStateList<NewGoat>, String>(
    save = { list -> list.map { ApiClient.json.encodeToString(NewGoat.serializer(), it) } },
    restore = { saved -> saved.map { ApiClient.json.decodeFromString(NewGoat.serializer(), it) }.toMutableStateList() },
)

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ReceiveForm(vm: AppViewModel, date: LocalDate, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var supplier by rememberSaveable { mutableStateOf("") }
    var cost by rememberSaveable { mutableStateOf("") }
    var tag by rememberSaveable { mutableStateOf("") }
    var weight by rememberSaveable { mutableStateOf("") }
    var gender by rememberSaveable { mutableStateOf("M") }
    var condition by rememberSaveable { mutableStateOf("fit") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }
    val goats = rememberSaveable(saver = goatListSaver) { mutableStateListOf() }

    fun addGoat() {
        val t = tag.trim()
        val w = num(weight)
        error = when {
            t.isEmpty() -> "Enter the goat's tag."
            goats.any { it.tag.equals(t, ignoreCase = true) } -> "That tag is already in this delivery."
            w == null || w <= 0 -> "Enter the goat's live weight in kg."
            else -> null
        }
        if (error == null) {
            goats.add(NewGoat(t, w!!, gender, condition))
            tag = ""
            weight = ""
            condition = "fit"
        }
    }

    fun save() {
        if (supplier.isBlank() || goats.isEmpty()) {
            error = "Enter the supplier and add at least one goat."
            return
        }
        busy = true
        error = null
        scope.launch {
            vm.api { receive(NewDelivery(date.format(isoDate), supplier.trim(), num(cost), goats.toList())) }
                .onSuccess {
                    Toast.makeText(context, "Saved delivery ${it.code}.", Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar("Receive goats", onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message("Delivery date: ${date.format(isoDate)}")
            OutlinedTextField(supplier, { supplier = it }, label = { Text("Supplier") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            val suggestions = lookups?.suppliers.orEmpty()
                .filter { supplier.isBlank() || (it.contains(supplier.trim(), ignoreCase = true) && !it.equals(supplier.trim(), ignoreCase = true)) }
                .take(6)
            if (suggestions.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    suggestions.forEach { SuggestionChip(onClick = { supplier = it }, label = { Text(it) }) }
                }
            }
            NumberField("Total cost paid", cost, { cost = it }, Modifier.fillMaxWidth())
            val c = num(cost)
            if (c != null && goats.isNotEmpty()) {
                Message("Average price per goat: ${fm(c / goats.size)} (${goats.size} goats)")
            }

            Text("Add goats", style = MaterialTheme.typography.titleMedium)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(tag, { tag = it }, label = { Text("Tag") }, singleLine = true, modifier = Modifier.weight(1f))
                NumberField("Live weight", weight, { weight = it }, Modifier.weight(1f), suffix = "kg")
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = gender == "M", onClick = { gender = "M" }, label = { Text("Male") })
                FilterChip(selected = gender == "F", onClick = { gender = "F" }, label = { Text("Female") })
            }
            Picker("Condition", conditions, condition, { condition = it }, Modifier.fillMaxWidth())
            OutlinedButton(onClick = ::addGoat, modifier = Modifier.fillMaxWidth()) { Text("Add goat") }

            if (goats.isEmpty()) {
                Message("No goats added yet.")
            } else {
                Message("${goats.size} goats · ${f1(goats.sumOf { it.weight })} kg total")
                goats.forEachIndexed { i, g ->
                    val cond = if (g.condition == "fit") "" else " · " + conditions.first { it.first == g.condition }.second
                    Text("${i + 1}. ${g.tag} · ${if (g.gender == "F") "Female" else "Male"} · ${f1(g.weight)} kg$cond")
                }
                OutlinedButton(onClick = { goats.removeAt(goats.lastIndex) }) { Text("Remove last") }
            }

            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) "Saving…" else "Save delivery") }
        }
    }
}
