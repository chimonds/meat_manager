package com.meatmanager.butchery.ui.screens

import android.widget.Toast
import androidx.activity.compose.BackHandler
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
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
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
        topBar = { AppTopBar("Slaughter", back, list.reload) },
        floatingActionButton = {
            if (user.canAdd("slau")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text("Record slaughter") })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val rows = list.data.orEmpty()
            val ok = rows.filter { !it.condemned }
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Stats(
                    "${rows.size}" to "Slaughtered",
                    "${rows.size - ok.size}" to "Condemned",
                    f1(ok.sumOf { it.carcassKg }) + " kg" to "Carcass",
                    f1(ok.sumOf { it.tripeKg }) + " kg" to "Tripe",
                )
            }
            ListState(list.loading, list.error, rows.isEmpty(), "No animals slaughtered on this day.", list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { s ->
                        val room = lookups?.coldRooms?.firstOrNull { it.id == s.cr }?.name ?: "–"
                        RecordCard(
                            title = "${lookups?.animalName(s.animal) ?: s.animal} ${s.tag}",
                            subtitle = if (s.condemned) "Condemned · ${f1(s.liveKg)} kg live · by ${s.by}"
                            else "${f1(s.liveKg)} kg live · tripe ${f1(s.tripeKg)} kg · $room · by ${s.by}",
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
    val typeName = picked?.let { lookups?.animalName(it.animal) } ?: "Animal"

    fun pick(g: WaitingAnimal) {
        pickedKey = "${g.lot}:${g.idx}"
        live = g.liveKg.toString()
        error = null
    }

    fun save(another: Boolean) {
        val g = picked ?: run { error = "Choose an animal first."; return }
        val lw = num(live) ?: 0.0
        val c = num(carcass)
        val t = num(tripe)
        error = when {
            lw <= 0 -> "Enter the live weight."
            condemned -> null
            c == null || c <= 0 -> "Enter the carcass weight."
            c > lw * maxPct / 100 -> "Carcass weight cannot be more than ${fm(maxPct)}% of the live weight (${f1(lw * maxPct / 100)} kg)."
            t == null -> "Enter the tripe (Matumbo) weight."
            t < 0 -> "Tripe (Matumbo) weight cannot be less than zero."
            maxTripe != null && t > maxTripe -> "Tripe (Matumbo) weight must be between 0 and ${fm(maxTripe)} kg."
            room == null -> "Choose the cold room."
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            val body = NewSlaughter(date.format(isoDate), g.lot, g.idx, lw, condemned, if (condemned) null else c, if (condemned) null else t, if (condemned) null else room)
            vm.api { slaughter(body) }
                .onSuccess {
                    savedCount++
                    if (another) {
                        Toast.makeText(context, "Saved ${it.tag}. Enter the next animal.", Toast.LENGTH_SHORT).show()
                        pickedKey = null
                        query = ""
                        live = ""
                        carcass = ""
                        tripe = ""
                        condemned = false
                        reloadGoats++
                    } else {
                        Toast.makeText(context, "Saved ${it.tag}.", Toast.LENGTH_SHORT).show()
                        close(true)
                    }
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar("Record slaughter", onBack = { close(savedCount > 0) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message("Slaughter date: ${date.format(isoDate)}")
            if (picked == null) {
                OutlinedTextField(query, { query = it }, label = { Text("Find animal by tag") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                val hits = waitingList.filter { query.isBlank() || it.tag.contains(query.trim(), ignoreCase = true) }.take(30)
                when {
                    waiting.loading && waitingList.isEmpty() -> Message("Loading animals…")
                    waiting.error != null -> Message(waiting.error, isError = true)
                    waitingList.isEmpty() -> Message("No animals are waiting for slaughter.")
                    hits.isEmpty() -> Message("No waiting animal has that tag. It may be slaughtered already or not fit.")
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
                Card(colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.primaryContainer)) {
                    Row(Modifier.fillMaxWidth().padding(14.dp), verticalAlignment = Alignment.CenterVertically) {
                        Column(Modifier.weight(1f)) {
                            Text("$typeName ${picked.tag}", style = MaterialTheme.typography.titleMedium)
                            Text("${picked.lotCode} · ${picked.supplier} · received ${picked.received}", style = MaterialTheme.typography.bodySmall)
                        }
                        OutlinedButton(onClick = { pickedKey = null }) { Text("Change") }
                    }
                }
                NumberField("Live weight", live, { live = it }, Modifier.fillMaxWidth(), suffix = "kg")
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Text("Condemned", Modifier.weight(1f))
                    Switch(checked = condemned, onCheckedChange = { condemned = it })
                }
                if (!condemned) {
                    NumberField("Carcass weight", carcass, { carcass = it }, Modifier.fillMaxWidth(), suffix = "kg")
                    num(live)?.let { Message("At most ${f1(it * maxPct / 100)} kg (${fm(maxPct)}% of live weight for $typeName).") }
                    NumberField("Tripe (Matumbo) weight", tripe, { tripe = it }, Modifier.fillMaxWidth(), suffix = "kg")
                    maxTripe?.let { Message("At most ${fm(it)} kg.") }
                    Picker("Cold room", rooms, room, { room = it }, Modifier.fillMaxWidth())
                }
                Message(error, isError = true)
                Button(onClick = { save(true) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) "Saving…" else "Save and next animal") }
                OutlinedButton(onClick = { save(false) }, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text("Save and close") }
            }
            if (picked == null) {
                Message(error, isError = true)
            }
        }
    }
}
