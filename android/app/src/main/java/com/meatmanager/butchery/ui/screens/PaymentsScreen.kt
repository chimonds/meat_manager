package com.meatmanager.butchery.ui.screens

import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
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
import androidx.compose.material3.Icon
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.NewPayment
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.Stats
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate
import com.meatmanager.butchery.ui.components.listPadding
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch
import java.time.LocalDate

@Composable
fun PaymentsScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    val lookups by vm.lookups.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    val list = rememberLoad(vm, date) { payments(date.format(isoDate)) }

    if (adding) {
        BackHandler { adding = false }
        PaymentForm(vm, date, close = { saved ->
            adding = false
            if (saved) {
                list.reload()
                vm.refresh()
            }
        })
        return
    }

    Scaffold(
        topBar = { AppTopBar("Payments", back, list.reload) },
        floatingActionButton = {
            if (user.canAdd("paysec")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text("Record payment") })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val rows = list.data.orEmpty()
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Stats(
                    fm(rows.sumOf { it.amount }) to "Received",
                    "${rows.size}" to "Payments",
                    fm(lookups?.customers.orEmpty().sumOf { maxOf(0.0, it.balance) }) to "Owed by customers",
                )
            }
            ListState(list.loading, list.error, rows.isEmpty(), "No payments on this day.", list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { p ->
                        RecordCard(
                            title = customerName(lookups, p.cust),
                            subtitle = p.method + (if (p.note.isNotBlank()) " · ${p.note}" else "") + " · by ${p.by}",
                            trailing = fm(p.amount),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun PaymentForm(vm: AppViewModel, date: LocalDate, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var customerId by rememberSaveable { mutableStateOf<String?>(null) }
    var amount by rememberSaveable { mutableStateOf("") }
    var method by rememberSaveable { mutableStateOf("Cash") }
    var note by rememberSaveable { mutableStateOf("") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }

    val customers = lookups?.customers.orEmpty()
    val customer = customers.firstOrNull { it.id == customerId }
    val a = num(amount) ?: 0.0

    fun save() {
        error = when {
            customerId == null -> "Choose a customer. Add customers when you record a sale."
            a <= 0 -> "Enter the amount received."
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            vm.api { pay(NewPayment(date.format(isoDate), customerId!!, a, method, note.trim())) }
                .onSuccess {
                    Toast.makeText(context, "Payment saved. Balance now ${fm(it.balanceAfter)}.", Toast.LENGTH_LONG).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar("Record payment", onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message("Payment date: ${date.format(isoDate)}")
            Picker("Customer", customers.map { it.id to it.name }, customerId, { customerId = it }, Modifier.fillMaxWidth())
            NumberField("Amount received", amount, { amount = it }, Modifier.fillMaxWidth())
            Picker("Method", lookups?.paymentMethods.orEmpty().map { it to it }, method, { method = it }, Modifier.fillMaxWidth())
            OutlinedTextField(note, { note = it }, label = { Text("Note (optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            if (customer != null) {
                val after = customer.balance - a
                var text = "Outstanding balance: ${fm(customer.balance)}."
                if (a > 0) {
                    text += if (after < -1e-9) " After this payment: ${fm(-after)} overpaid (credit)." else " Expected balance after payment: ${fm(after)}."
                }
                Message(text, isError = a > 0 && after < -1e-9)
            }
            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) "Saving…" else "Save payment") }
        }
    }
}
