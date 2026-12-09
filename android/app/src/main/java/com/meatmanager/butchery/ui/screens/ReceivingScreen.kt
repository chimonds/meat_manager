package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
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
import androidx.compose.material3.ElevatedCard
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
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.ApiClient
import com.meatmanager.butchery.data.NewDelivery
import com.meatmanager.butchery.data.NewAnimal
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.f1
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch
import java.time.LocalDate

// A getter, so the labels follow the current language.
internal val conditions get() = listOf("fit" to t("Fit to slaughter"), "recovering" to t("Recovering (hold)"), "sick" to t("Sick (do not slaughter)"))

@Composable
fun ReceivingScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    val lookups by vm.lookups.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    var editingId by rememberSaveable { mutableStateOf<String?>(null) }
    // Deliveries opened to show their animals.
    var expanded by rememberSaveable { mutableStateOf(listOf<String>()) }
    val lots = rememberLoad(vm, date) { deliveries(date.format(isoDate)) }
    // Editing a delivery needs the edit-and-remove right, as on the web.
    val canEdit = user.canAdd("recv") && (user.admin || user.manage)

    val editing = lots.data?.firstOrNull { it.id == editingId }
    if (editing != null) {
        BackHandler { editingId = null }
        EditDeliveryForm(vm, editing, close = { saved ->
            editingId = null
            if (saved) {
                lots.reload()
                vm.refresh()
            }
        })
        return
    }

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
        topBar = { AppTopBar(t("Receiving"), back, lots.reload) },
        floatingActionButton = {
            if (user.canAdd("recv")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text(t("Receive animals")) })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val data = lots.data.orEmpty()
            ListState(lots.loading, lots.error, data.isEmpty(), t("No deliveries on this day."), lots.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(data, key = { it.id }) { lot ->
                        val animal = lookups?.animalName(lot.animal) ?: lot.animal
                        val open = lot.id in expanded
                        ElevatedCard(Modifier.fillMaxWidth()) {
                            Row(
                                Modifier.fillMaxWidth().clickable { expanded = if (open) expanded - lot.id else expanded + lot.id }.padding(14.dp),
                                verticalAlignment = Alignment.CenterVertically,
                            ) {
                                Column(Modifier.weight(1f)) {
                                    Text((if (open) "▾ " else "▸ ") + "${lot.code} · $animal · ${lot.supplier}", style = MaterialTheme.typography.titleMedium)
                                    Text(
                                        t(":n animals · :kg kg live · cost :cost · by :name", "n" to lot.count, "kg" to f1(lot.liveKg), "cost" to fm(lot.cost), "name" to lot.by),
                                        style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    )
                                }
                                Text("${lot.count}", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                            }
                            if (open) {
                                DeliveryAnimals(lot, canEdit) { editingId = lot.id }
                            }
                        }
                    }
                }
            }
        }
    }
}

private val herdSaver = listSaver<SnapshotStateList<NewAnimal>, String>(
    save = { list -> list.map { ApiClient.json.encodeToString(NewAnimal.serializer(), it) } },
    restore = { saved -> saved.map { ApiClient.json.decodeFromString(NewAnimal.serializer(), it) }.toMutableStateList() },
)

@OptIn(ExperimentalLayoutApi::class)
@Composable
private fun ReceiveForm(vm: AppViewModel, date: LocalDate, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var animalChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var supplier by rememberSaveable { mutableStateOf("") }
    var cost by rememberSaveable { mutableStateOf("") }
    var tag by rememberSaveable { mutableStateOf("") }
    var weight by rememberSaveable { mutableStateOf("") }
    var gender by rememberSaveable { mutableStateOf("M") }
    var condition by rememberSaveable { mutableStateOf("fit") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }
    val herd = rememberSaveable(saver = herdSaver) { mutableStateListOf() }
    val animals = lookups?.animals.orEmpty()
    // One animal type per delivery; the first type is offered until another is chosen.
    val animal = animalChoice?.takeIf { id -> animals.any { it.id == id } } ?: animals.firstOrNull()?.id

    fun addAnimal() {
        val tg = tag.trim()
        val w = num(weight)
        error = when {
            tg.isEmpty() -> t("Enter the animal's tag.")
            herd.any { it.tag.equals(tg, ignoreCase = true) } -> t("That tag is already in this delivery.")
            w == null || w <= 0 -> t("Enter the animal's live weight in kg.")
            else -> null
        }
        if (error == null) {
            herd.add(NewAnimal(tg, w!!, gender, condition))
            tag = ""
            weight = ""
            condition = "fit"
        }
    }

    fun save() {
        error = when {
            animal == null -> t("Choose the animal type.")
            supplier.isBlank() || herd.isEmpty() -> t("Enter the supplier and add at least one animal.")
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            vm.api { receive(NewDelivery(date.format(isoDate), animal!!, supplier.trim(), num(cost), herd.toList())) }
                .onSuccess {
                    Toast.makeText(context, t("Saved delivery :code.", "code" to it.code), Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar(t("Receive animals"), onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message(t("Delivery date: :date", "date" to date.format(isoDate)))
            Picker(t("Animal type (one type per delivery)"), animals.map { it.id to t(it.name) }, animal, { animalChoice = it }, Modifier.fillMaxWidth())
            OutlinedTextField(supplier, { supplier = it }, label = { Text(t("Supplier")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            val suggestions = lookups?.suppliers.orEmpty()
                .filter { supplier.isBlank() || (it.contains(supplier.trim(), ignoreCase = true) && !it.equals(supplier.trim(), ignoreCase = true)) }
                .take(6)
            if (suggestions.isNotEmpty()) {
                FlowRow(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    suggestions.forEach { SuggestionChip(onClick = { supplier = it }, label = { Text(it) }) }
                }
            }
            NumberField(t("Total cost paid"), cost, { cost = it }, Modifier.fillMaxWidth())
            val c = num(cost)
            if (c != null && herd.isNotEmpty()) {
                Message(t("Average price per animal: :price (:n animals)", "price" to fm(c / herd.size), "n" to herd.size))
            }

            Text(t("Add animals"), style = MaterialTheme.typography.titleMedium)
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(tag, { tag = it }, label = { Text(t("Tag")) }, singleLine = true, modifier = Modifier.weight(1f))
                NumberField(t("Live weight"), weight, { weight = it }, Modifier.weight(1f), suffix = "kg")
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                FilterChip(selected = gender == "M", onClick = { gender = "M" }, label = { Text(t("Male")) })
                FilterChip(selected = gender == "F", onClick = { gender = "F" }, label = { Text(t("Female")) })
            }
            Picker(t("Condition"), conditions, condition, { condition = it }, Modifier.fillMaxWidth())
            OutlinedButton(onClick = ::addAnimal, modifier = Modifier.fillMaxWidth()) { Text(t("Add animal")) }

            if (herd.isEmpty()) {
                Message(t("No animals added yet."))
            } else {
                Message(t(":n animals · :kg kg total", "n" to herd.size, "kg" to f1(herd.sumOf { it.weight })))
                herd.forEachIndexed { i, g ->
                    val cond = if (g.condition == "fit") "" else " · " + conditions.first { it.first == g.condition }.second
                    Text("${i + 1}. ${g.tag} · ${if (g.gender == "F") "Female" else "Male"} · ${f1(g.weight)} kg$cond")
                }
                OutlinedButton(onClick = { herd.removeAt(herd.lastIndex) }) { Text(t("Remove last")) }
            }

            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) t("Saving…") else t("Save delivery")) }
        }
    }
}
