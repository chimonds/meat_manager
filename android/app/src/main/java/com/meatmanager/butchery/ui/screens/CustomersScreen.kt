package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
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
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material3.Button
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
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
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.NewCustomer
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.ListState
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.NumberField
import com.meatmanager.butchery.ui.components.Picker
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.listPadding
import com.meatmanager.butchery.ui.components.num
import kotlinx.coroutines.launch

@Composable
fun CustomersScreen(vm: AppViewModel, user: User, back: () -> Unit, open: (String) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val lookupsError by vm.lookupsError.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    var query by rememberSaveable { mutableStateOf("") }

    if (adding) {
        BackHandler { adding = false }
        CustomerForm(vm, user, close = { saved ->
            adding = false
            if (saved) vm.refresh()
        })
        return
    }

    Scaffold(
        topBar = { AppTopBar(t("Customers"), back, vm::refresh) },
        floatingActionButton = {
            if (user.canAdd("custsec")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text(t("Add customer")) })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            OutlinedTextField(
                query, { query = it }, label = { Text(t("Search by name or phone")) }, singleLine = true,
                modifier = Modifier.fillMaxWidth().padding(horizontal = 16.dp, vertical = 8.dp),
            )
            val all = lookups?.customers.orEmpty()
            val rows = all.filter { query.isBlank() || it.name.contains(query.trim(), true) || it.phone.contains(query.trim()) }
            ListState(lookups == null, lookupsError, rows.isEmpty(), if (all.isEmpty()) t("No customers yet.") else t("No customer matches."), vm::refresh) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { c ->
                        val rep = lookups?.reps?.firstOrNull { it.id == c.rep }?.name
                        RecordCard(
                            title = c.name,
                            subtitle = listOfNotNull(c.phone.ifBlank { null }, rep?.let { t("Rep: :name", "name" to it) }, c.creditLimit?.let { t("Limit :amount", "amount" to fm(it)) })
                                .joinToString(" · ").ifBlank { "–" },
                            trailing = fm(c.balance),
                            onClick = { open(c.id) },
                        )
                    }
                }
            }
        }
    }
}

@Composable
fun CustomerDetailScreen(vm: AppViewModel, id: String, back: () -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val detail = rememberLoad(vm, id) { customer(id) }
    val c = detail.data

    Scaffold(topBar = { AppTopBar(c?.name ?: t("Customer"), back, detail.reload) }) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            ListState(detail.loading, detail.error, c == null, t("Customer not found."), detail.reload) {
                c!!
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    item {
                        Text(t("Balance owed: :amount", "amount" to fm(c.balance)), style = MaterialTheme.typography.titleLarge)
                        Message(
                            listOfNotNull(
                                c.phone.ifBlank { null }?.let { t("Phone :phone", "phone" to it) },
                                lookups?.reps?.firstOrNull { it.id == c.rep }?.name?.let { t("Sales rep :name", "name" to it) },
                                c.climit?.let { t("Credit limit :amount", "amount" to fm(it)) },
                                c.ob?.let { t("Opening balance :amount", "amount" to fm(it)) },
                            ).joinToString(" · "),
                        )
                        val prices = c.prices.flatMap { (animal, byItem) ->
                            byItem.filterValues { it != null }.map { (item, price) -> productLabel(lookups, animal, item) to price }
                        }
                        if (prices.isNotEmpty()) {
                            Message(t("Prices: ") + prices.joinToString(", ") { "${it.first} ${fm(it.second)}" })
                        }
                    }
                    item { Text(t("Recent sales"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(top = 8.dp)) }
                    if (c.recentSales.isEmpty()) item { Message(t("No sales yet.")) }
                    items(c.recentSales, key = { "s" + it.id }) { s ->
                        RecordCard(s.date, "${productLabel(lookups, s.animal, s.item)} · ${fm(s.qty)} ${s.unit} · " + t("paid :amount", "amount" to fm(s.paid)), fm(s.total))
                    }
                    item { Text(t("Recent payments"), style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(top = 8.dp)) }
                    if (c.recentPayments.isEmpty()) item { Message(t("No payments yet.")) }
                    items(c.recentPayments, key = { "p" + it.id }) { p ->
                        RecordCard(p.date, t(p.method) + if (p.note.isNotBlank()) " · ${p.note}" else "", fm(p.amount))
                    }
                }
            }
        }
    }
}

@Composable
private fun CustomerForm(vm: AppViewModel, user: User, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var name by rememberSaveable { mutableStateOf("") }
    var phone by rememberSaveable { mutableStateOf("") }
    var rep by rememberSaveable { mutableStateOf<String?>(null) }
    var opening by rememberSaveable { mutableStateOf("0") }
    var limit by rememberSaveable { mutableStateOf("") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }
    val canSetLimit = user.admin || user.manage

    fun save() {
        val ob = num(opening)
        error = when {
            name.isBlank() -> t("Enter the customer name.")
            lookups?.customers.orEmpty().any { it.name.equals(name.trim(), ignoreCase = true) } -> t("A customer with that name already exists.")
            rep == null -> t("Choose a sales rep for this customer.")
            ob == null -> t("Enter the opening balance (0 if the customer owes nothing).")
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            vm.api { addCustomer(NewCustomer(name.trim(), phone.trim(), rep!!, ob!!, if (canSetLimit) num(limit) else null)) }
                .onSuccess {
                    Toast.makeText(context, t("Customer added."), Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar(t("Add customer"), onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            OutlinedTextField(name, { name = it }, label = { Text(t("Name")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            OutlinedTextField(
                phone, { phone = it }, label = { Text(t("Phone")) }, singleLine = true,
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), modifier = Modifier.fillMaxWidth(),
            )
            Picker(t("Sales rep"), lookups?.reps.orEmpty().map { it.id to it.name }, rep, { rep = it }, Modifier.fillMaxWidth())
            NumberField(t("Opening balance owed"), opening, { opening = it }, Modifier.fillMaxWidth())
            if (canSetLimit) {
                NumberField(t("Credit limit (blank for none)"), limit, { limit = it }, Modifier.fillMaxWidth())
            }
            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) t("Saving…") else t("Save customer")) }
        }
    }
}
