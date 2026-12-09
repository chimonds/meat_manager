package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.BorderStroke
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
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
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.OutlinedCard
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.NewSlaughter
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.data.WaitingAnimal
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.Stats
import com.meatmanager.butchery.ui.components.f1
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch
import java.time.LocalDate

@Composable
fun SlaughterScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    val lookups by vm.lookups.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    val list = rememberLoad(vm, date) { slaughters(date.format(isoDate)) }

    if (adding) {
        BackHandler { adding = false }
        SlaughterForm(vm, date, close = { saved ->
            adding = false
            if (saved) {
                list.reload()
                vm.refresh()
            }
        })
        return
    }

    Scaffold(
        topBar = { AppTopBar(t("Slaughter"), back, list.reload) },
        floatingActionButton = {
            if (user.canAdd("slau")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text(t("Record slaughter")) })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val rows = list.data.orEmpty()
            val ok = rows.filter { !it.condemned }
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Stats(
                    "${rows.size}" to t("Slaughtered"),
                    "${rows.size - ok.size}" to t("Condemned"),
                    f1(ok.sumOf { it.carcassKg }) + " kg" to t("Carcass"),
                    f1(ok.sumOf { it.tripeKg }) + " kg" to t("Tripe"),
                )
            }
            ListState(list.loading, list.error, rows.isEmpty(), t("No animals slaughtered on this day."), list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { s ->
                        val room = lookups?.coldRooms?.firstOrNull { it.id == s.cr }?.name ?: "–"
                        RecordCard(
                            title = "${lookups?.animalName(s.animal) ?: s.animal} ${s.tag}",
                            subtitle = if (s.condemned) t("Condemned · :kg kg live · by :name", "kg" to f1(s.liveKg), "name" to s.by)
                            else t(":kg kg live · tripe :tripe kg · :room · by :name", "kg" to f1(s.liveKg), "tripe" to f1(s.tripeKg), "room" to room, "name" to s.by),
                            trailing = if (s.condemned) "✕" else f1(s.carcassKg) + " kg",
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun SlaughterForm(vm: AppViewModel, date: LocalDate, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var reloadGoats by remember { mutableIntStateOf(0) }
    val waiting = rememberLoad(vm, reloadGoats) { waitingAnimals() }
    var query by rememberSaveable { mutableStateOf("") }
    var pickedKey by rememberSaveable { mutableStateOf<String?>(null) }
    var live by rememberSaveable { mutableStateOf("") }
    var carcass by rememberSaveable { mutableStateOf("") }
    var tripe by rememberSaveable { mutableStateOf("") }
    var condemned by rememberSaveable { mutableStateOf(false) }
    var room by rememberSaveable { mutableStateOf<String?>(null) }
    var ownerChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var slaughtererChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var vetChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }
    var savedCount by rememberSaveable { mutableIntStateOf(0) }

    val waitingList = waiting.data.orEmpty()
    val picked: WaitingAnimal? = waitingList.firstOrNull { "${it.lot}:${it.idx}" == pickedKey }
    val rooms = lookups?.coldRooms.orEmpty().map { it.id to it.name }
    // Limits of the picked animal's type (goat defaults until the lookups arrive).
    val type = lookups?.animals?.firstOrNull { it.id == picked?.animal }
    val maxPct = type?.carcassPct ?: 60.0
    val maxTripe = if (type != null) type.tripeMax else 6.0
    val minLive = type?.minLive?.takeIf { it > 0 }
    val typeName = picked?.let { lookups?.animalName(it.animal) } ?: t("Animal")
    // Slaughter fees: who did the work, defaulting to whoever did the last slaughter.
    val providers = lookups?.providers.orEmpty()
    fun chosen(kind: String, choice: String?) = (choice ?: lookups?.lastProviders?.get(kind))?.takeIf { id -> providers.any { it.id == id && it.role == kind } }
    val ownerId = chosen("owner", ownerChoice)
    val slaughtererId = chosen("slaughter", slaughtererChoice)
    val vetId = chosen("vet", vetChoice)
    val fees = type?.fees.orEmpty().filterValues { it > 0 }
    val feeLabels = mapOf("owner" to t("Slaughter owner"), "slaughter" to t("Slaughter guy"), "vet" to t("Vet"))

    fun pick(g: WaitingAnimal) {
        pickedKey = "${g.lot}:${g.idx}"
        live = g.liveKg.toString()
        error = null
    }

    fun save(another: Boolean) {
        val g = picked ?: run { error = t("Choose an animal first."); return }
        val lw = num(live) ?: 0.0
        val c = num(carcass)
        val tw = num(tripe)
        error = when {
            lw <= 0 -> t("Enter the live weight.")
            minLive != null && lw < minLive -> t(":animal must weigh at least :min kg live to be slaughtered (this one is :kg kg).", "animal" to typeName, "min" to fm(minLive), "kg" to fm(lw))
            condemned -> null
            c == null || c <= 0 -> t("Enter the carcass weight.")
            c > lw * maxPct / 100 -> t("Carcass weight cannot be more than :pct% of the live weight (:kg kg).", "pct" to fm(maxPct), "kg" to f1(lw * maxPct / 100))
            tw == null -> t("Enter the tripe (Matumbo) weight.")
            tw < 0 -> t("Tripe (Matumbo) weight cannot be less than zero.")
            maxTripe != null && tw > maxTripe -> t("Tripe (Matumbo) weight must be between 0 and :kg kg.", "kg" to fm(maxTripe))
            room == null -> t("Choose the cold room.")
            else -> null
        }
        // Condemned or not, the providers of every fee charged must be chosen.
        if (error == null) {
            error = when {
                "owner" in fees && ownerId == null -> t("Choose the slaughter owner.")
                "slaughter" in fees && slaughtererId == null -> t("Choose the slaughter guy.")
                "vet" in fees && vetId == null -> t("Choose the vet.")
                else -> null
            }
        }
        if (error != null) return
        busy = true
        scope.launch {
            val body = NewSlaughter(date.format(isoDate), g.lot, g.idx, lw, condemned, if (condemned) null else c, if (condemned) null else tw, if (condemned) null else room, ownerId, slaughtererId, vetId)
            vm.api { slaughter(body) }
                .onSuccess {
                    savedCount++
                    if (another) {
                        Toast.makeText(context, t("Saved :tag. Enter the next animal.", "tag" to it.tag), Toast.LENGTH_SHORT).show()
                        pickedKey = null
                        query = ""
                        live = ""
                        carcass = ""
                        tripe = ""
                        condemned = false
                        reloadGoats++
                    } else {
                        Toast.makeText(context, t("Saved :tag.", "tag" to it.tag), Toast.LENGTH_SHORT).show()
                        close(true)
                    }
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar(t("Record slaughter"), onBack = { close(savedCount > 0) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message(t("Slaughter date: :date", "date" to date.format(isoDate)))
            if (picked == null) {
                OutlinedTextField(query, { query = it }, label = { Text(t("Find animal by tag")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
                val hits = waitingList.filter { query.isBlank() || it.tag.contains(query.trim(), ignoreCase = true) }.take(30)
                when {
                    waiting.loading && waitingList.isEmpty() -> Message(t("Loading animals…"))
                    waiting.error != null -> Message(waiting.error, isError = true)
                    waitingList.isEmpty() -> Message(t("No animals are waiting for slaughter."))
                    hits.isEmpty() -> Message(t("No waiting animal has that tag. It may be slaughtered already or not fit."))
                }
                hits.forEach { g ->
                    RecordCard(
                        title = "${g.tag} · ${lookups?.animalName(g.animal) ?: g.animal}",
                        subtitle = "${g.lotCode} · ${g.supplier} · ${if (g.gender == "F") "Female" else if (g.gender == "M") "Male" else "–"}",
                        trailing = f1(g.liveKg) + " kg",
                        onClick = { pick(g) },
                    )
                }
            } else {
                OutlinedCard(border = BorderStroke(2.dp, MaterialTheme.colorScheme.primary), colors = CardDefaults.outlinedCardColors(containerColor = MaterialTheme.colorScheme.surfaceContainerLow)) {
                    Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text("$typeName ${picked.tag}", style = MaterialTheme.typography.titleMedium)
                            Text("${picked.lotCode} · ${picked.supplier} · " + t("received :date", "date" to picked.received), style = MaterialTheme.typography.bodySmall)
                        }
                        OutlinedButton(onClick = { pickedKey = null }) { Text(t("Change")) }
                    }
                }
                NumberField(t("Live weight"), live, { live = it }, Modifier.fillMaxWidth(), suffix = "kg")
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text(t("Condemned"), Modifier.weight(1f))
                    Switch(checked = condemned, onCheckedChange = { condemned = it })
                }
                if (!condemned) {
                    NumberField(t("Carcass weight"), carcass, { carcass = it }, Modifier.fillMaxWidth(), suffix = "kg")
                    num(live)?.let { Message(t("At most :kg kg (:pct% of live weight for :animal).", "kg" to f1(it * maxPct / 100), "pct" to fm(maxPct), "animal" to typeName)) }
                    NumberField(t("Tripe (Matumbo) weight"), tripe, { tripe = it }, Modifier.fillMaxWidth(), suffix = "kg")
                    maxTripe?.let { Message(t("At most :kg kg.", "kg" to fm(it))) }
                    Picker(t("Cold room"), rooms, room, { room = it }, Modifier.fillMaxWidth())
                }
                Picker(t("Slaughter owner"), providers.filter { it.role == "owner" }.map { it.id to it.name }, ownerId, { ownerChoice = it }, Modifier.fillMaxWidth())
                Picker(t("Slaughter guy"), providers.filter { it.role == "slaughter" }.map { it.id to it.name }, slaughtererId, { slaughtererChoice = it }, Modifier.fillMaxWidth())
                Picker(t("Vet"), providers.filter { it.role == "vet" }.map { it.id to it.name }, vetId, { vetChoice = it }, Modifier.fillMaxWidth())
                Message(
                    if (fees.isEmpty()) t("No slaughter fees are set for :animal.", "animal" to typeName.lowercase())
                    else t("Fees: :fees", "fees" to fees.entries.joinToString(" · ") { "${feeLabels[it.key] ?: it.key} ${fm(it.value)}" }),
                )
                Message(error, isError = true)
                Button(onClick = { save(true) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) t("Saving…") else t("Save and next animal")) }
                OutlinedButton(onClick = { save(false) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(t("Save and close")) }
            }
            if (picked == null) {
                Message(error, isError = true)
            }
        }
    }
}
