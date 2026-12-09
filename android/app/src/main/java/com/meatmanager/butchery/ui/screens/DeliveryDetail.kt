package com.meatmanager.butchery.ui.screens

import android.widget.Toast
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.DatePicker
import androidx.compose.material3.DatePickerDialog
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.SelectableDates
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.rememberDatePickerState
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
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.ApiClient
import com.meatmanager.butchery.data.DeliveryAnimal
import com.meatmanager.butchery.data.EditAnimal
import com.meatmanager.butchery.data.Lot
import com.meatmanager.butchery.data.UpdateDelivery
import com.meatmanager.butchery.data.t
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.f1
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch
import kotlinx.serialization.Serializable
import java.time.Instant
import java.time.LocalDate
import java.time.ZoneOffset

/** A number as typed in a form: 30, 27.5 (no grouping, always a dot). */
private fun plain(v: Double) = if (v % 1.0 == 0.0) v.toLong().toString() else v.toString()

fun genderLabel(g: String?) = when (g) {
    "F" -> t("Female")
    "M" -> t("Male")
    else -> "–"
}

fun conditionLabel(c: String) = t(
    when (c) {
        "recovering" -> "Recovering"
        "sick" -> "Sick"
        else -> "Fit to slaughter"
    },
)

/** What became of an animal: its condition while waiting, or when it was slaughtered, condemned or sold live. */
private fun statusLabel(a: DeliveryAnimal) = when (a.status) {
    "slaughtered" -> t("Slaughtered :date", "date" to a.slaughterDate.orEmpty()) +
        (a.carcassKg?.let { " · " + t(":kg kg carcass", "kg" to f1(it)) } ?: "")
    "condemned" -> t("Condemned") + " " + a.slaughterDate.orEmpty()
    "sold" -> t("Sold live :date", "date" to a.slaughterDate.orEmpty())
    else -> conditionLabel(a.condition)
}

/** A delivery's animals, shown under its card when it is expanded. */
@Composable
fun DeliveryAnimals(lot: Lot, canEdit: Boolean, onEdit: () -> Unit) {
    Column(Modifier.fillMaxWidth().padding(start = 14.dp, end = 14.dp, bottom = 12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
        HorizontalDivider()
        if (lot.animals.isEmpty()) {
            Message(t("No individual animal records for this delivery."))
        }
        lot.animals.forEach { a ->
            Row(verticalAlignment = Alignment.CenterVertically) {
                Column(Modifier.weight(1f)) {
                    Text("${a.idx + 1}. ${a.tag}", style = MaterialTheme.typography.titleSmall)
                    Text(
                        "${genderLabel(a.gender)} · ${f1(a.weight)} kg · ${statusLabel(a)}",
                        style = MaterialTheme.typography.bodySmall,
                        color = if (a.status == "waiting" && a.condition != "fit") MaterialTheme.colorScheme.error else MaterialTheme.colorScheme.onSurfaceVariant,
                    )
                }
            }
        }
        if (canEdit) {
            OutlinedButton(onClick = onEdit, modifier = Modifier.fillMaxWidth()) { Text(t("Edit delivery")) }
        }
    }
}

/** One animal in the edit form. Animals already slaughtered ([locked]) cannot be changed or removed. */
@Serializable
private data class EditRow(
    val idx: Int?,
    val tag: String,
    val weight: String,
    val gender: String,
    val condition: String,
    val locked: Boolean = false,
    val status: String = "",
)

private val rowsSaver = listSaver<SnapshotStateList<EditRow>, String>(
    save = { list -> list.map { ApiClient.json.encodeToString(EditRow.serializer(), it) } },
    restore = { saved -> saved.map { ApiClient.json.decodeFromString(EditRow.serializer(), it) }.toMutableStateList() },
)

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun EditDeliveryForm(vm: AppViewModel, lot: Lot, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var date by rememberSaveable { mutableStateOf(lot.date) }
    var supplier by rememberSaveable { mutableStateOf(lot.supplier) }
    var cost by rememberSaveable { mutableStateOf(if (lot.cost == 0.0) "" else plain(lot.cost)) }
    var picking by rememberSaveable { mutableStateOf(false) }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }
    val rows = rememberSaveable(saver = rowsSaver) {
        lot.animals.map {
            EditRow(it.idx, it.tag, plain(it.weight), it.gender ?: "M", it.condition, it.status != "waiting", statusLabel(it))
        }.toMutableStateList()
    }
    val animalName = lookups?.animalName(lot.animal) ?: t(lot.animal)

    fun save() {
        val tags = rows.map { it.tag.trim().lowercase() }
        error = when {
            supplier.isBlank() -> t("Enter the supplier and add at least one animal.")
            rows.isEmpty() -> t("Enter the supplier and add at least one animal.")
            rows.any { it.tag.isBlank() } -> t("Enter the animal's tag.")
            tags.size != tags.toSet().size -> t("That tag is already in this delivery.")
            rows.any { (num(it.weight) ?: 0.0) <= 0 } -> t("Enter the animal's live weight in kg.")
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            val body = UpdateDelivery(
                date = date,
                supplier = supplier.trim(),
                cost = num(cost),
                animals = rows.map { EditAnimal(it.idx, it.tag.trim(), num(it.weight)!!, it.gender, it.condition) },
            )
            vm.api { updateDelivery(lot.id, body) }
                .onSuccess {
                    Toast.makeText(context, t("Delivery :code saved.", "code" to it.code), Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    if (picking) {
        val today = LocalDate.now()
        val state = rememberDatePickerState(
            initialSelectedDateMillis = runCatching { LocalDate.parse(date) }.getOrDefault(today).atStartOfDay(ZoneOffset.UTC).toInstant().toEpochMilli(),
            selectableDates = object : SelectableDates {
                override fun isSelectableDate(utcTimeMillis: Long) =
                    !Instant.ofEpochMilli(utcTimeMillis).atZone(ZoneOffset.UTC).toLocalDate().isAfter(today)
            },
        )
        DatePickerDialog(
            onDismissRequest = { picking = false },
            confirmButton = {
                TextButton(onClick = {
                    state.selectedDateMillis?.let { date = Instant.ofEpochMilli(it).atZone(ZoneOffset.UTC).toLocalDate().format(isoDate) }
                    picking = false
                }) { Text(t("Save")) }
            },
            dismissButton = { TextButton(onClick = { picking = false }) { Text(t("Cancel")) } },
        ) { DatePicker(state) }
    }

    Scaffold(topBar = { AppTopBar(t("Edit delivery :code", "code" to lot.code), onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message(t("Animal type: :animal", "animal" to animalName))
            OutlinedTextField(
                date, {}, readOnly = true, label = { Text(t("Delivery date")) }, singleLine = true,
                trailingIcon = { TextButton(onClick = { picking = true }) { Text(t("Change")) } },
                modifier = Modifier.fillMaxWidth().clickable { picking = true },
            )
            OutlinedTextField(supplier, { supplier = it }, label = { Text(t("Supplier")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            NumberField(t("Total cost paid"), cost, { cost = it }, Modifier.fillMaxWidth())

            Text(t("Animals"), style = MaterialTheme.typography.titleMedium)
            if (rows.any { it.locked }) {
                Message(t("Animals already slaughtered cannot be changed or removed."))
            }
            rows.forEachIndexed { i, row ->
                ElevatedCard(
                    Modifier.fillMaxWidth(),
                    colors = if (row.locked) CardDefaults.elevatedCardColors(containerColor = MaterialTheme.colorScheme.surfaceVariant) else CardDefaults.elevatedCardColors(),
                ) {
                    Column(Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                        if (row.locked) {
                            Text("${i + 1}. ${row.tag}", style = MaterialTheme.typography.titleSmall)
                            Text("${genderLabel(row.gender)} · ${row.weight} kg · ${row.status}", style = MaterialTheme.typography.bodySmall)
                        } else {
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                OutlinedTextField(row.tag, { rows[i] = row.copy(tag = it) }, label = { Text(t("Tag")) }, singleLine = true, modifier = Modifier.weight(1f))
                                NumberField(t("Live weight"), row.weight, { rows[i] = row.copy(weight = it) }, Modifier.weight(1f), suffix = "kg")
                            }
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp), verticalAlignment = Alignment.CenterVertically) {
                                FilterChip(selected = row.gender == "M", onClick = { rows[i] = row.copy(gender = "M") }, label = { Text(t("Male")) })
                                FilterChip(selected = row.gender == "F", onClick = { rows[i] = row.copy(gender = "F") }, label = { Text(t("Female")) })
                            }
                            Picker(t("Condition"), conditions, row.condition, { rows[i] = row.copy(condition = it) }, Modifier.fillMaxWidth())
                            TextButton(onClick = { rows.removeAt(i) }) { Text(t("Remove")) }
                        }
                    }
                }
            }
            OutlinedButton(
                onClick = { rows.add(EditRow(null, "", "", "M", "fit")) },
                modifier = Modifier.fillMaxWidth(),
            ) { Text(t("Add animal")) }
            Message(t(":n animals · :kg kg total", "n" to rows.size, "kg" to f1(rows.sumOf { num(it.weight) ?: 0.0 })))

            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) t("Saving…") else t("Save changes")) }
        }
    }
}
