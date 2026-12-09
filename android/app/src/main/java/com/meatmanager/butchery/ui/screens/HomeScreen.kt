package com.meatmanager.butchery.ui.screens

import com.meatmanager.butchery.data.t
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.automirrored.filled.ExitToApp
import androidx.compose.material.icons.automirrored.filled.List
import androidx.compose.material.icons.filled.AccountCircle
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Build
import androidx.compose.material.icons.filled.Done
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.vector.ImageVector
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.data.Dashboard
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.DateBar
import com.meatmanager.butchery.ui.components.LanguagePicker
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.ColdRoomCard
import com.meatmanager.butchery.ui.components.MoneyPie
import com.meatmanager.butchery.ui.components.RecordCard
import com.meatmanager.butchery.ui.components.SectionHeader
import com.meatmanager.butchery.ui.components.StatCard
import com.meatmanager.butchery.ui.components.SalesChart
import com.meatmanager.butchery.ui.components.fm
import com.meatmanager.butchery.ui.components.isoDate

/** A page of the app: route, title, the web page's section id (for permissions) and icon. */
data class Page(val route: String, val title: String, val section: String, val icon: ImageVector, val hint: String)

val Pages = listOf(
    Page("receiving", "Receiving", "recv", Icons.Default.Add, "Record a delivery of live animals"),
    Page("slaughter", "Slaughter", "slau", Icons.Default.Build, "Weigh each animal after slaughter"),
    Page("sales", "Sales", "sales", Icons.Default.ShoppingCart, "Sell from a sales rep's cold room"),
    Page("payments", "Payments", "paysec", Icons.Default.Done, "Money received from customers"),
    Page("customers", "Customers", "custsec", Icons.Default.Person, "Balances and contact details"),
    Page("fees", "Slaughter fees", "exps", Icons.Default.AccountCircle, "Pay the slaughter owner, slaughter guy and vet"),
    Page("checklist", "Checklist", "chk", Icons.AutoMirrored.Filled.List, "Today's tasks"),
)

@Composable
fun HomeScreen(vm: AppViewModel, user: User, open: (String) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val lookupsError by vm.lookupsError.collectAsState()
    val brand by vm.brand.collectAsState()
    val date by vm.workDate.collectAsState()
    val pages = Pages.filter { user.canView(it.section) }
    // Reloads with the date, and after every save (each one refreshes the lookups).
    val dashboard = rememberLoad(vm, date to lookups) { dashboard(date.format(isoDate)) }

    Scaffold(topBar = {
        AppTopBar(brand.name, onBack = null, onRefresh = { vm.refresh(); dashboard.reload() }) {
            IconButton(onClick = vm::signOut) { Icon(Icons.AutoMirrored.Filled.ExitToApp, contentDescription = t("Sign out")) }
        }
    }) { inner ->
        Column(Modifier.fillMaxSize().padding(inner)) {
            DateBar(date, vm::setWorkDate)
            LazyColumn(
                Modifier.fillMaxSize(),
                contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp),
                verticalArrangement = Arrangement.spacedBy(10.dp),
            ) {
                item { Text(t("Hello, :name", "name" to user.name), style = MaterialTheme.typography.titleLarge) }
                dashboard.data?.waiting?.let { item { StatCard("$it", t("Animals still waiting")) } }
                val rooms = lookups?.coldRooms.orEmpty()
                if (rooms.isNotEmpty()) {
                    item { SectionHeader(t("Cold room stock")) }
                    items(rooms) { room -> ColdRoomCard(room) { lookups?.animalName(it) ?: it } }
                }
                dashboard.data?.let { d ->
                    if (d.salesTotal != null || d.salesPaid != null || d.payments != null) {
                        item { SectionHeader(t("Sales")) }
                        item { MoneyPie(d.salesTotal, moneyReceived(d)) }
                    }
                    d.salesByDay?.let { item { SalesChart(it) } }
                    d.owed?.let { item { StatCard(fm(it), t("Owed by customers")) } }
                }
                dashboard.error?.let { item { Message(it, isError = true) } }
                if (pages.isEmpty()) {
                    item { Message(t("Your account has no access to any page yet. Ask an administrator to give you a role.")) }
                }
                if (pages.isNotEmpty()) {
                    item { SectionHeader(t("Pages")) }
                }
                items(pages) { page ->
                    RecordCard(t(page.title), t(page.hint), onClick = { open(page.route) }, leading = {
                        Box(Modifier.size(40.dp).background(MaterialTheme.colorScheme.primaryContainer, CircleShape), contentAlignment = Alignment.Center) {
                            Icon(page.icon, contentDescription = null, tint = MaterialTheme.colorScheme.onPrimaryContainer)
                        }
                    })
                }
                lookupsError?.let { item { Message(it, isError = true) } }
                item { LanguagePicker(vm, Modifier.padding(top = 12.dp)) }
            }
        }
    }
}

/** What was paid at sales plus customers' payments, or null when the role can see neither. */
private fun moneyReceived(d: Dashboard): Double? =
    if (d.salesPaid != null || d.payments != null) (d.salesPaid ?: 0.0) + (d.payments ?: 0.0) else null
