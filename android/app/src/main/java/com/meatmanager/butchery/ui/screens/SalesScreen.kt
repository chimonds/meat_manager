package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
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
import androidx.compose.foundation.layout.navigationBarsPadding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material3.Button
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExtendedFloatingActionButton
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Surface
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.saveable.rememberSaveable
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.Lookups
import com.meatmanager.butchery.data.NewSale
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
import kotlin.math.max
import kotlin.math.round

private const val WALK_IN = ""
private const val NEW_CUSTOMER = "__new"
private const val LIVE = "Live"

fun itemLabel(item: String) = t(
    when (item) {
        "Tripe" -> "Tripe (Matumbo)"
        "Live" -> "Live animal"
        else -> item
    },
)

/** A product is an item of an animal type: "Goat carcass", "Cow tripe (Matumbo)". */
fun productLabel(lookups: Lookups?, animal: String, item: String) =
    t(":animal :item", "animal" to (lookups?.animalName(animal) ?: t(animal)), "item" to itemLabel(item).replaceFirstChar { it.lowercase() })

fun customerName(lookups: Lookups?, id: String) =
    if (id.isEmpty()) t("Walk-in") else lookups?.customers?.firstOrNull { it.id == id }?.name ?: "–"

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
        topBar = { AppTopBar(t("Sales"), back, list.reload) },
        floatingActionButton = {
            if (user.canAdd("sales")) {
                ExtendedFloatingActionButton(onClick = { adding = true }, icon = { Icon(Icons.Default.Add, null) }, text = { Text(t("Record sale")) })
            }
        },
    ) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            val rows = list.data.orEmpty()
            Column(Modifier.padding(horizontal = 16.dp, vertical = 8.dp)) {
                Stats(
                    fm(rows.sumOf { it.total }) to t("Sales"),
                    fm(rows.sumOf { it.paid }) to t("Paid at sale"),
                    fm(rows.sumOf { it.total - it.paid }) to t("On credit"),
                )
            }
            ListState(list.loading, list.error, rows.isEmpty(), t("No sales on this day."), list.reload) {
                LazyColumn(contentPadding = listPadding, verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    items(rows, key = { it.id }) { s ->
                        RecordCard(
                            title = customerName(lookups, s.cust),
                            subtitle = "${productLabel(lookups, s.animal, s.item)} · ${fm(s.qty)} ${s.unit} × ${fm(s.price)} · " + t("paid :amount", "amount" to fm(s.paid)) + " · " + t("by :name", "name" to s.by),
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
    var priceListChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var unitChoice by rememberSaveable { mutableStateOf("pcs") }
    var qty by rememberSaveable { mutableStateOf("") }
    var paid by rememberSaveable { mutableStateOf("") }
    // Selling animals alive: the delivery, the positions ticked ("0,2") and the price agreed with the buyer.
    var lotChoice by rememberSaveable { mutableStateOf<String?>(null) }
    var tickedText by rememberSaveable { mutableStateOf("") }
    var agreed by rememberSaveable { mutableStateOf("") }
    var tagQuery by rememberSaveable { mutableStateOf("") }
    var tagNote by rememberSaveable { mutableStateOf<String?>(null) }
    var error by rememberSaveable { mutableStateOf<String?>(null) }
    var busy by rememberSaveable { mutableStateOf(false) }

    val live = item == LIVE
    // Every animal type at once, so a tag can be found whatever type is chosen.
    val liveList = rememberLoad(vm, live) { if (live) liveAnimals() else emptyList() }

    val l = lookups
    if (l == null) {
        Scaffold(topBar = { AppTopBar(t("Record sale"), onBack = { close(false) }, onRefresh = vm::refresh) }) { inner ->
            Column(Modifier.padding(inner).padding(16.dp)) { Message(vm.lookupsError.collectAsState().value ?: t("Loading…")) }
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
        "Head", "Skin" -> "pcs"
        "Carcass", "Tripe" -> "kg"
        else -> unitChoice
    }
    val animal = animalChoice?.takeIf { id -> l.animals.any { it.id == id } } ?: l.animals.firstOrNull()?.id ?: "goat"
    val product = productLabel(l, animal, item)
    // The customer's own price list (the walk-in list for walk-ins) when the role may use it, or the only list it may use.
    val ownPriceList = customer?.priceList?.takeIf { it.isNotEmpty() } ?: l.walkInPriceList
    val priceList = l.priceLists.firstOrNull { it.id == priceListChoice }
        ?: if (priceListChoice == null) l.priceLists.firstOrNull { it.id == ownPriceList } ?: l.priceLists.singleOrNull() else null
    // Prices and stock are kept per animal type.
    val price = priceList?.prices?.get(animal)?.get(item)
    val q = num(qty) ?: 0.0
    val waiting = liveList.data.orEmpty().filter { it.animal == animal }
    val lots = waiting.groupBy { it.lot }
    val lotId = lotChoice?.takeIf { it in lots } ?: lots.keys.firstOrNull()
    val ticked = tickedText.split(',').mapNotNull { it.toIntOrNull() }.toSet()
    val tickedHere = lots[lotId].orEmpty().map { it.idx }.filter { it in ticked }
    val total = when {
        live -> round((num(agreed) ?: 0.0) * 100) / 100
        price != null -> round(q * price * 100) / 100
        else -> 0.0
    }
    val paidAmount = num(paid) ?: if (walkIn) total else 0.0
    val stock = room?.let { r -> if (item in listOf("Carcass", "Tripe", "Head", "Skin")) r.stock[animal]?.of(item) ?: 0.0 else null }

    fun save() {
        error = when {
            customerId == null -> t("Choose the customer.")
            customerId == NEW_CUSTOMER && newName.isBlank() -> t("Enter the new customer name.")
            rep == null -> t("Choose the sales rep.")
            live && lotId == null -> t("Choose the delivery the animals come from.")
            live && tickedHere.isEmpty() -> t("Tick the animals sold.")
            live && total <= 0 -> t("Enter the price agreed with the buyer.")
            live && paidAmount > total + 1e-9 -> t("Amount paid cannot be more than the sale total (:total). Record extra money as a payment.", "total" to fm(total))
            live && walkIn && paidAmount < total - 1e-9 -> t("Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.")
            live -> null
            room == null -> t("This sales rep has no cold room. Set one on the Sales reps page first.")
            q <= 0 -> t("Enter the quantity.")
            l.priceLists.isEmpty() -> t("Your role cannot sell with any price list. Ask an administrator.")
            priceList == null -> t("Choose a price list.")
            price == null -> t("No price is set for :product in this price list. Ask an administrator to add it in the Prices tab.", "product" to product.lowercase())
            stock != null && q > stock + 1e-9 -> t("Not enough stock. Only :qty :unit of :product left in :room.", "qty" to fm(stock), "unit" to unit, "product" to product.lowercase(), "room" to room.name)
            paidAmount > total + 1e-9 -> t("Amount paid cannot be more than the sale total (:total). Record extra money as a payment.", "total" to fm(total))
            walkIn && paidAmount < total - 1e-9 -> t("Walk-in customers pay in full at the sale. To sell on credit, choose or add a named customer.")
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
                unit = if (live) "pcs" else unit,
                qty = if (live) tickedHere.size.toDouble() else q,
                paid = num(paid),
                priceList = priceList?.id.takeIf { !live },
                lot = lotId.takeIf { live },
                animals = tickedHere.takeIf { live },
                agreedPrice = total.takeIf { live },
            )
            vm.api { sell(body) }
                .onSuccess {
                    Toast.makeText(context, t("Sale saved: :amount.", "amount" to fm(it.total)), Toast.LENGTH_SHORT).show()
                    close(true)
                }
                .onFailure {
                    error = it.message
                    // Someone may have just slaughtered or sold one of the animals.
                    if (live) liveList.reload()
                }
            busy = false
        }
    }

    // Fields in pairs and the total, any error and Save pinned at the bottom, so the form needs little scrolling.
    Scaffold(
        topBar = { AppTopBar(t("Record sale"), onBack = { close(false) }) },
        bottomBar = {
            Surface(tonalElevation = 3.dp, shadowElevation = 8.dp) {
                Column(Modifier.fillMaxWidth().navigationBarsPadding().imePadding().padding(horizontal = 16.dp, vertical = 10.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Message(error, isError = true)
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.spacedBy(12.dp)) {
                        Column(Modifier.weight(1f)) {
                            Text(t("Total"), style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
                            Text(fm(total), style = MaterialTheme.typography.titleLarge)
                        }
                        Button(onClick = ::save, enabled = !busy) { Text(if (busy) t("Saving…") else t("Save sale")) }
                    }
                }
            }
        },
    ) { inner ->
        Column(
            Modifier.fillMaxSize().padding(inner).verticalScroll(rememberScrollState()).padding(horizontal = 16.dp, vertical = 12.dp),
            verticalArrangement = Arrangement.spacedBy(8.dp),
        ) {
            Message(t("Sale date: :date", "date" to date.format(isoDate)))
            val customerOptions = listOf(WALK_IN to t("Walk-in customer")) + l.customers.filter { it.active }.map { it.id to it.name } + (NEW_CUSTOMER to t("New customer…"))
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Picker(t("Customer"), customerOptions, customerId, { customerId = it; priceListChoice = null }, Modifier.weight(1f))
                Picker(t("Sales rep"), l.reps.map { it.id to it.name }, repId, { repChoice = it }, Modifier.weight(1f), enabled = lockedRep == null)
            }
            if (customerId == NEW_CUSTOMER) {
                OutlinedTextField(newName, { newName = it }, label = { Text(t("New customer name")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
            }
            if (customer != null) {
                val after = customer.balance + max(0.0, total - paidAmount)
                var text = t("Balance owed: :amount.", "amount" to fm(customer.balance))
                customer.creditLimit?.let { lim ->
                    text += " " + t("Credit limit: :limit. Available: :available.", "limit" to fm(lim), "available" to fm(max(0.0, lim - customer.balance)))
                    if (total > 0) text += " " + t("After this sale: :amount.", "amount" to fm(after))
                }
                Message(text, isError = customer.creditLimit != null && after > customer.creditLimit + 1e-9)
            }
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                Picker(t("Animal type"), l.animals.map { it.id to t(it.name) }, animal, { animalChoice = it }, Modifier.weight(1f))
                Picker(t("Item"), l.items.map { it to itemLabel(it) }, item, { item = it }, Modifier.weight(1f))
            }
            if (live) {
                LiveTagSearch(liveList.data.orEmpty(), l::animalName, tagQuery, { tagQuery = it; tagNote = null }, tagNote) { a ->
                    // One sale takes animals from one delivery: picking from another delivery starts the ticks again.
                    val other = a.lot != lotId && tickedHere.isNotEmpty()
                    animalChoice = a.animal
                    lotChoice = a.lot
                    tickedText = (if (a.lot == lotId) ticked + a.idx else setOf(a.idx)).joinToString(",")
                    tagQuery = ""
                    tagNote = t("Ticked :tag.", "tag" to a.tag) +
                        if (other) " " + t("Animals of one sale come from one delivery, so the animals ticked in the other delivery were cleared.") else ""
                }
                LiveAnimalsPicker(lots, lotId, liveList.loading, liveList.error, ticked, { lotChoice = it }, { tickedText = it.joinToString(",") })
                NumberField(t("Price agreed with the buyer (for all the animals ticked) *"), agreed, { agreed = it }, Modifier.fillMaxWidth())
                Message(if (tickedHere.isNotEmpty()) t("Animals ticked: :n.", "n" to tickedHere.size.toString()) else null)
            } else {
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    NumberField(t("Quantity"), qty, { qty = it }, Modifier.weight(1f), suffix = unit)
                    if (item == "Other") {
                        Picker(t("Unit"), listOf("kg" to "kg", "pcs" to "pcs"), unitChoice, { unitChoice = it }, Modifier.weight(1f))
                    } else if (l.priceLists.isNotEmpty()) {
                        Picker(t("Price list"), l.priceLists.map { it.id to it.name }, priceList?.id, { priceListChoice = it }, Modifier.weight(1f))
                    }
                }
                when {
                    rep == null -> Message(t("Choose a sales rep to see the stock in their cold room."))
                    room == null -> Message(t("This sales rep has no cold room. Set one on the Sales reps page."), isError = true)
                    stock == null -> Message(t("Cold room: :room", "room" to room.name))
                    else -> {
                        val left = stock - q
                        Message(
                            t("Cold room :room. :product in stock: :qty :unit", "room" to room.name, "product" to product, "qty" to fm(stock), "unit" to unit) +
                                if (q > 0) ". " + (if (left < -1e-9) t("Not enough stock: short by :qty :unit.", "qty" to fm(-left), "unit" to unit) else t("After this sale: :qty :unit remaining.", "qty" to fm(left), "unit" to unit)) else "",
                            isError = left < -1e-9,
                        )
                    }
                }
                if (l.priceLists.isEmpty()) {
                    Message(t("Your role cannot sell with any price list. Ask an administrator."), isError = true)
                } else if (item == "Other") {
                    Picker(t("Price list"), l.priceLists.map { it.id to it.name }, priceList?.id, { priceListChoice = it }, Modifier.fillMaxWidth())
                }
                if (priceList != null) {
                    Message(
                        if (customerId == null) null
                        else if (price != null) t("Price: :price per :unit (from the price list).", "price" to fm(price), "unit" to unit)
                        else t("No price is set for this item. Ask an administrator to add it in the Prices tab."),
                        isError = customerId != null && price == null,
                    )
                }
            }
            NumberField(
                if (walkIn) t("Amount paid (walk-ins pay in full)") else t("Amount paid now"),
                paid, { paid = it }, Modifier.fillMaxWidth(),
            )
        }
    }
}

/**
 * Finding an animal to sell alive by its tag, among the animals still waiting of every type.
 * Up to six matches are offered (exact matches first); tapping one ticks it.
 */
@Composable
private fun LiveTagSearch(waiting: List<WaitingAnimal>, typeName: (String) -> String, query: String, onQuery: (String) -> Unit, note: String?, onPick: (WaitingAnimal) -> Unit) {
    OutlinedTextField(query, onQuery, label = { Text(t("Find an animal by tag")) }, singleLine = true, modifier = Modifier.fillMaxWidth())
    val q = query.trim().lowercase()
    if (q.isEmpty()) {
        Message(note)
        return
    }
    val hits = waiting.filter { q in it.tag.lowercase() }
    val shown = hits.filter { it.tag.lowercase() == q }.ifEmpty { hits }.take(6)
    if (shown.isEmpty()) {
        Message(t("No waiting animal has that tag. It may be slaughtered or sold already."))
        return
    }
    shown.forEach { a ->
        ElevatedCard(Modifier.fillMaxWidth().clickable { onPick(a) }) {
            Text(
                listOf(a.tag, typeName(a.animal), a.lotCode, genderLabel(a.gender), t(":kg kg live", "kg" to f1(a.liveKg))).filter { it.isNotBlank() }.joinToString(" · "),
                Modifier.padding(14.dp),
                style = MaterialTheme.typography.bodyMedium,
            )
        }
    }
}

/**
 * Selling animals alive: the delivery they come from, then a tick for each animal sold.
 * [lots] are the animals still waiting, by delivery, newest delivery first.
 */
@Composable
private fun LiveAnimalsPicker(
    lots: Map<String, List<WaitingAnimal>>,
    lotId: String?,
    loading: Boolean,
    error: String?,
    ticked: Set<Int>,
    onLot: (String) -> Unit,
    onTicked: (Set<Int>) -> Unit,
) {
    when {
        error != null -> return Message(error, isError = true)
        loading && lots.isEmpty() -> return Message(t("Loading…"))
        lots.isEmpty() -> return Message(t("No animals of this type are waiting"))
    }
    val options = lots.map { (id, animals) ->
        val a = animals.first()
        id to listOf(a.lotCode, a.received, a.supplier, t(":n waiting", "n" to animals.size.toString())).filter { it.isNotBlank() }.joinToString(" · ")
    }
    Picker(t("Delivery the animals come from *"), options, lotId, { onLot(it); onTicked(emptySet()) }, Modifier.fillMaxWidth())
    Message(t("Tick the animals sold. Animals already slaughtered or sold are not listed."))
    lots[lotId].orEmpty().forEach { a ->
        val on = a.idx in ticked
        val toggle = { onTicked(if (on) ticked - a.idx else ticked + a.idx) }
        ElevatedCard(Modifier.fillMaxWidth().clickable(onClick = toggle)) {
            Row(Modifier.padding(end = 14.dp), verticalAlignment = Alignment.CenterVertically) {
                Checkbox(checked = on, onCheckedChange = { toggle() })
                Text(
                    listOfNotNull(a.tag, genderLabel(a.gender), t(":kg kg live", "kg" to f1(a.liveKg)), conditionLabel(a.status).takeIf { a.status != "fit" }).joinToString(" · "),
                    style = MaterialTheme.typography.bodyMedium,
                )
            }
        }
    }
}
