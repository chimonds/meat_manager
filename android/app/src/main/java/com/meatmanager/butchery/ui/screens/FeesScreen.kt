package com.meatmanager.butchery.ui.screens

import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.clickable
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
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.Checkbox
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.FeePayment
import com.meatmanager.butchery.data.NewFeePayment
import com.meatmanager.butchery.data.ProviderOwed
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.data.t
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.Stats
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import kotlinx.coroutines.launch

/** "owner" → "Slaughter owner", in the app's language. */
fun feeKindLabel(kind: String) = t(
    when (kind) {
        "owner" -> "Slaughter owner"
        "slaughter" -> "Slaughter guy"
        "vet" -> "Vet"
        else -> kind
    },
)

/** Slaughter fees: what each provider is owed, paying them, and the latest payments. */
@Composable
fun FeesScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var payingId by rememberSaveable { mutableStateOf<String?>(null) }
    var undoing by remember { mutableStateOf<FeePayment?>(null) }
    val summary = rememberLoad(vm, Unit) { fees() }
    val data = summary.data
    val canPay = user.canAdd("exps")
    // Undoing changes records already saved: it needs the edit-and-remove right, as on the web.
    val canUndo = user.admin || (user.manage && user.canAdd("exps"))

    val paying = data?.providers?.firstOrNull { it.id == payingId }
    if (paying != null) {
        BackHandler { payingId = null }
        PayForm(vm, paying, close = { saved ->
            payingId = null
            if (saved) summary.reload()
        })
        return
    }

    undoing?.let { p ->
        AlertDialog(
            onDismissRequest = { undoing = null },
            title = { Text(t("Undo this payment?")) },
            text = { Text(t("The fees it paid will be unpaid again.")) },
            confirmButton = {
                TextButton(onClick = {
                    undoing = null
                    scope.launch {
                        vm.api { undoFeePayment(p.id) }
                            .onSuccess {
                                Toast.makeText(context, t("Payment undone. Its fees are unpaid again."), Toast.LENGTH_SHORT).show()
                                summary.reload()
                            }
                            .onFailure { Toast.makeText(context, it.message, Toast.LENGTH_LONG).show() }
                    }
                }) { Text(t("Undo")) }
            },
            dismissButton = { TextButton(onClick = { undoing = null }) { Text(t("Cancel")) } },
        )
    }

    Scaffold(topBar = { AppTopBar(t("Slaughter fees"), back, summary.reload) }) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            ListState(summary.loading, summary.error, data == null, "", summary.reload) {
                val d = data!!
                val names = d.providers.associate { it.id to it.name }
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    item {
                        Stats(
                            fm(d.owed) to t("Owed to providers"),
                            "${d.providers.sumOf { it.fees.size }}" to t("Unpaid fees"),
                        )
                    }
                    if (d.unassigned > 0) {
                        item { Message(t(":n unpaid fees have no provider. Choose the providers by editing those slaughter entries.", "n" to d.unassigned), isError = true) }
                    }
                    item { Text(t("Service providers"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(top = 8.dp)) }
                    if (d.providers.isEmpty()) {
                        item { Message(t("No providers yet. Add them on the Slaughter fees page on the web.")) }
                    } else if (canPay && d.owed > 0) {
                        item { Message(t("Tap a provider to pay them.")) }
                    }
                    items(d.providers.sortedWith(compareByDescending<ProviderOwed> { it.owed }.thenBy { it.name }), key = { it.id }) { p ->
                        RecordCard(
                            title = p.name,
                            subtitle = listOfNotNull(
                                feeKindLabel(p.role),
                                p.phone.ifBlank { null },
                                t(":n unpaid", "n" to p.fees.size).takeIf { p.fees.isNotEmpty() },
                                t("Paid so far :amount", "amount" to fm(p.paid)),
                            ).joinToString(" · "),
                            trailing = fm(p.owed),
                            onClick = if (canPay && p.fees.isNotEmpty()) ({ payingId = p.id }) else null,
                        )
                    }
                    item { Text(t("Recent payments"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(top = 8.dp)) }
                    if (d.payments.isEmpty()) item { Message(t("No payments yet.")) }
                    items(d.payments, key = { "pay-" + it.id }) { p ->
                        Card(Modifier.fillMaxWidth()) {
                            Row(Modifier.padding(start = 14.dp, top = 10.dp, bottom = 10.dp, end = 6.dp), verticalAlignment = Alignment.CenterVertically) {
                                Column(Modifier.weight(1f)) {
                                    Text(names[p.provider] ?: t("Unknown"), style = MaterialTheme.typography.titleMedium)
                                    Text(
                                        listOfNotNull(p.date, t(p.method), p.note.ifBlank { null }, t("by :name", "name" to p.by)).joinToString(" · "),
                                        style = MaterialTheme.typography.bodySmall,
                                        color = MaterialTheme.colorScheme.onSurfaceVariant,
                                    )
                                }
                                Text(fm(p.amount), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
                                if (canUndo) {
                                    TextButton(onClick = { undoing = p }) { Text(t("Undo")) }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

/** Pays one provider: their unpaid fees, all ticked, oldest first. */
@Composable
private fun PayForm(vm: AppViewModel, p: ProviderOwed, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val date by vm.workDate.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var unticked by rememberSaveable { mutableStateOf(listOf<String>()) }
    var method by rememberSaveable { mutableStateOf("Cash") }
    var note by rememberSaveable { mutableStateOf("") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }

    val chosen = p.fees.filter { it.id !in unticked }
    val total = chosen.sumOf { it.amount }
    val methods = lookups?.paymentMethods.orEmpty().ifEmpty { listOf("Cash", "Mobile money", "Bank", "Other") }

    fun save() {
        if (chosen.isEmpty()) {
            error = t("Tick at least one fee to pay.")
            return
        }
        busy = true
        error = null
        scope.launch {
            vm.api { payFees(NewFeePayment(p.id, chosen.map { it.id }, date.format(isoDate), method, note.trim())) }
                .onSuccess {
                    Toast.makeText(context, t("Paid :name :amount.", "name" to p.name, "amount" to fm(total)), Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar(t("Pay :name", "name" to p.name), onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message(t("Payment date: :date", "date" to date.format(isoDate)))
            Message(t("Tick the fees this payment covers. All unpaid fees are ticked, oldest first."))
            p.fees.forEach { f ->
                val ticked = f.id !in unticked
                val toggle = { unticked = if (ticked) unticked + f.id else unticked - f.id }
                Card(Modifier.fillMaxWidth().clickable(onClick = toggle)) {
                    Row(Modifier.padding(end = 14.dp), verticalAlignment = Alignment.CenterVertically) {
                        Checkbox(checked = ticked, onCheckedChange = { toggle() })
                        Column(Modifier.weight(1f)) {
                            Text("${lookups?.animalName(f.animal) ?: t(f.animal)} ${f.tag}", style = MaterialTheme.typography.titleSmall)
                            Text("${f.date} · ${feeKindLabel(f.kind)}", style = MaterialTheme.typography.bodySmall)
                        }
                        Text(fm(f.amount), style = MaterialTheme.typography.titleSmall)
                    }
                }
            }
            Text(t("Paying :amount for :n fees.", "amount" to fm(total), "n" to chosen.size), style = MaterialTheme.typography.titleLarge)
            Picker(t("Method"), methods.map { it to t(it) }, method, { method = it }, Modifier.fillMaxWidth())
            OutlinedTextField(note, { note = it }, label = { Text(t("Note (optional)")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) t("Saving…") else t("Save payment")) }
        }
    }
}
