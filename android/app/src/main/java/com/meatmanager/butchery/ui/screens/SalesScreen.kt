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
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.Lookups
import com.meatmanager.butchery.data.NewSale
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
import kotlin.math.max
import kotlin.math.round

private const val WALK_IN = ""
private const val NEW_CUSTOMER = "__new"

fun itemLabel(item: String) = if (item == "Tripe") "Tripe (Matumbo)" else item

/** A product is an item of an animal type: "Goat carcass", "Cow tripe (Matumbo)". */
fun productLabel(lookups: Lookups?, animal: String, item: String) =
    (lookups?.animalName(animal) ?: animal) + " " + itemLabel(item).replaceFirstChar { it.lowercase() }

fun customerName(lookups: Lookups?, id: String) =
    if (id.isEmpty()) "Walk-in" else lookups?.customers?.firstOrNull { it.id == id }?.name ?: "–"

@Composable
fun SalesScreen(vm: AppViewModel, user: User, back: () -> Unit) {
    val date by vm.workDate.collectAsState()
    val lookups by vm.lookups.collectAsState()
    var adding by rememberSaveable { mutableStateOf(false) }
    val list = rememberLoad(vm, date) { sales(date.format(isoDate)) }

    if (adding) {
        BackHandler { adding = false }
        SaleForm(vm, date, close = { saved ->
            adding = false
            if (saved) {
                list.reload()
                vm.refresh()
            }
        })
        return
    }

    Scaffold(
        topBar = { AppTopBar("Sales", back, list.reload) },
        floatingActionButton = {
            if (user.canAdd("sales")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text("Record sale") })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val rows = list.data.orEmpty()
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Stats(
                    fm(rows.sumOf { it.total }) to "Sales",
                    fm(rows.sumOf { it.paid }) to "Paid at sale",
                    fm(rows.sumOf { it.total - it.paid }) to "On credit",
                )
            }
            ListState(list.loading, list.error, rows.isEmpty(), "No sales on this day.", list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { s ->
                        RecordCard(
                            title = customerName(lookups, s.cust),
                            subtitle = "${productLabel(lookups, s.animal, s.item)} · ${fm(s.qty)} ${s.unit} × ${fm(s.price)} · paid ${fm(s.paid)} · by ${s.by}",
                            trailing = fm(s.total),
                        )
                    }
                }
            }
        }
    }
}

@Composable
private fun SaleForm(vm: AppViewModel, date: LocalDate, close: (saved: Boolean) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val context = LocalContext.current
    val scope = rememberCoroutineScope()
    var customerId by rememberSaveable { mutableStateOf<String?>(null) }
    var newName by rememberSaveable { mutableStateOf("") }
    var repChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var animalChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var item by rememberSaveable { mutableStateOf("Carcass") }
    var unitChoice by rememberSaveable { mutableStateOf("pcs") }
    var qty by rememberSaveable { mutableStateOf("") }
    var paid by rememberSaveable { mutableStateOf("") }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }

    val l = lookups
    if (l == null) {
        Scaffold(topBar = { AppTopBar("Record sale", onBack = { close(false) }, onRefresh = vm::refresh) }) { inner ->
            Column(Modifier.padding(inner).padding(16.dp)) { Message(vm.lookupsError.collectAsState().value ?: "Loading…") }
        }
        return
    }

    val customer = l.customers.firstOrNull { it.id == customerId }
    val walkIn = customerId == WALK_IN
    // A customer with a sales rep always buys through that rep, as on the web page.
    val lockedRep = customer?.rep?.takeIf { r -> l.reps.any { it.id == r } }
    val repId = lockedRep ?: repChoice
    val rep = l.reps.firstOrNull { it.id == repId }
    val room = l.coldRooms.firstOrNull { it.id == rep?.coldRoom }
    val unit = when (item) {
        "Head" -> "pcs"
        "Carcass", "Tripe" -> "kg"
        else -> unitChoice
    }
    val animal = animalChoice?.takeIf { id -> l.animals.any { it.id == id } } ?: l.animals.firstOrNull()?.id ?: "goat"
    val product = productLabel(l, animal, item)
    // Prices and stock are kept per animal type.
    val price = (customer?.prices ?: l.walkInPrices)[animal]?.get(item)
    val q = num(qty) ?: 0.0
    val total = if (price != null) round(q * price * 100) / 100 else 0.0
    val paidAmount = num(paid) ?: if (walkIn) total else 0.0
    val stock = room?.let { r -> if (item in listOf("Carcass", "Tripe", "Head")) r.stock[animal]?.of(item) ?: 0.0 else null }

    fun save() {
        error = when {
            customerId == null -> "Choose the customer."
            customerId == NEW_CUSTOMER && newName.isBlank() -> "Enter the new customer name."
            rep == null -> "Choose the sales rep."
            room == null -> "This sales rep has no cold room. Set one on the Sales reps page first."
            q <= 0 -> "Enter the quantity."
            price == null -> "No price is set for ${product.lowercase()} for this customer. Ask an administrator to add it in the Prices tab."
            stock != null && q > stock + 1e-9 -> "Not enough stock. Only ${fm(stock)} $unit of ${product.lowercase()} left in ${room.name}."
            paidAmount > total + 1e-9 -> "Amount paid cannot be more than the sale total (${fm(total)}). Record extra money as a payment."
            walkIn && paidAmount < total - 1e-9 -> "Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer."
            else -> null
        }
        if (error != null) return
        busy = true
        scope.launch {
            val body = NewSale(
                date = date.format(isoDate),
                customer = customerId.takeIf { it != NEW_CUSTOMER && it != WALK_IN },
                newCustomer = newName.trim().takeIf { customerId == NEW_CUSTOMER },
                rep = repId,
                animal = animal,
                item = item,
                unit = unit,
                qty = q,
                paid = num(paid),
            )
            vm.api { sell(body) }
                .onSuccess {
                    Toast.makeText(context, "Sale saved: ${fm(it.total)}.", Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure { error = it.message }
            busy = false
        }
    }

    Scaffold(topBar = { AppTopBar("Record sale", onBack = { close(false) }) }) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).imePadding().verticalScroll(rememberScrollState()).padding(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            Message("Sale date: ${date.format(isoDate)}")
            val customerOptions = listOf(WALK_IN to "Walk-in customer") + l.customers.map { it.id to it.name } + (NEW_CUSTOMER to "New customer…")
            Picker("Customer", customerOptions, customerId, { customerId = it }, Modifier.fillMaxWidth())
            if (customerId == NEW_CUSTOMER) {
                OutlinedTextField(newName, { newName = it }, label = { Text("New customer name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
            }
            Picker("Sales rep", l.reps.map { it.id to it.name }, repId, { repChoice = it }, Modifier.fillMaxWidth(), enabled = lockedRep == null)
            Picker("Animal type", l.animals.map { it.id to it.name }, animal, { animalChoice = it }, Modifier.fillMaxWidth())
            Picker("Item", l.items.map { it to itemLabel(it) }, item, { item = it }, Modifier.fillMaxWidth())
            if (item == "Skin" || item == "Other") {
                Picker("Unit", listOf("kg" to "kg", "pcs" to "pcs"), unitChoice, { unitChoice = it }, Modifier.fillMaxWidth())
            }
            NumberField("Quantity", qty, { qty = it }, Modifier.fillMaxWidth(), suffix = unit)
            when {
                rep == null -> Message("Choose a sales rep to see the stock in their cold room.")
                room == null -> Message("This sales rep has no cold room. Set one on the Sales reps page.", isError = true)
                stock == null -> Message("Cold room: ${room.name}")
                else -> {
                    val left = stock - q
                    Message(
                        "Cold room ${room.name}. $product in stock: ${fm(stock)} $unit" +
                            if (q > 0) (if (left < -1e-9) ". Not enough stock: short by ${fm(-left)} $unit." else ". After this sale: ${fm(left)} $unit remaining.") else "",
                        isError = left < -1e-9,
                    )
                }
            }
            Message(
                if (customerId == null) null
                else if (price != null) "Price: ${fm(price)} per $unit (from the price list)."
                else "No price is set for this item. Ask an administrator to add it in the Prices tab.",
                isError = customerId != null && price == null,
            )
            if (total > 0) {
                Text("Total: ${fm(total)}", style = MaterialTheme.typography.titleLarge)
            }
            NumberField(
                if (walkIn) "Amount paid (walk-ins pay in full)" else "Amount paid now",
                paid, { paid = it }, Modifier.fillMaxWidth(),
            )
            if (customer != null) {
                val after = customer.balance + max(0.0, total - paidAmount)
                var text = "Balance owed: ${fm(customer.balance)}."
                customer.creditLimit?.let { lim ->
                    text += " Credit limit: ${fm(lim)}. Available: ${fm(max(0.0, lim - customer.balance))}."
                    if (total > 0) text += " After this sale: ${fm(after)}."
                }
                Message(text, isError = customer.creditLimit != null && after > customer.creditLimit + 1e-9)
            }
            Message(error, isError = true)
            Button(onClick = ::save, enabled = !busy, modifier = Modifier.fillMaxWidth()) { Text(if (busy) "Saving…" else "Save sale") }
        }
    }
}
