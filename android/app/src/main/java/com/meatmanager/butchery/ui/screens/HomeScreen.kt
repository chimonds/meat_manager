package com.meatmanager.butchery.ui.screens

import androidx.compose.foundation.layout.Arrangement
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
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Build
import androidx.compose.material.icons.filled.Done
import androidx.compose.material.icons.filled.Person
import androidx.compose.material.icons.filled.ShoppingCart
import androidx.compose.material3.Card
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
import com.meatmanager.butchery.ui.components.AppTopBar
import com.meatmanager.butchery.ui.components.Message
import com.meatmanager.butchery.ui.components.fm

/** A page of the app: route, title, the web page's section id (for permissions) and icon. */
data class Page(val route: String, val title: String, val section: String, val icon: ImageVector, val hint: String)

val Pages = listOf(
    Page("receiving", "Receiving", "recv", Icons.Default.Add, "Record a delivery of live animals"),
    Page("slaughter", "Slaughter", "slau", Icons.Default.Build, "Weigh each animal after slaughter"),
    Page("sales", "Sales", "sales", Icons.Default.ShoppingCart, "Sell from a sales rep's cold room"),
    Page("payments", "Payments", "paysec", Icons.Default.Done, "Money received from customers"),
    Page("customers", "Customers", "custsec", Icons.Default.Person, "Balances and contact details"),
    Page("checklist", "Checklist", "chk", Icons.AutoMirrored.Filled.List, "Today's tasks"),
)

@Composable
fun HomeScreen(vm: AppViewModel, user: User, open: (String) -> Unit) {
    val lookups by vm.lookups.collectAsState()
    val lookupsError by vm.lookupsError.collectAsState()
    val pages = Pages.filter { user.canView(it.section) }

    Scaffold(topBar = {
        AppTopBar("Butchery log", onBack = null, onRefresh = vm::refresh) {
            IconButton(onClick = vm::signOut) { Icon(Icons.AutoMirrored.Filled.ExitToApp, contentDescription = "Sign out") }
        }
    }) { inner ->
        LazyColumn(
            Modifier.fillMaxSize().padding(inner),
            contentPadding = androidx.compose.foundation.layout.PaddingValues(16.dp),
            verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
            item { Text("Hello, ${user.name}", style = MaterialTheme.typography.titleLarge) }
            if (pages.isEmpty()) {
                item { Message("Your account has no access to any page yet. Ask an administrator to give you a role.") }
            }
            items(pages) { page ->
                Card(onClick = { open(page.route) }, modifier = Modifier.fillMaxWidth()) {
                    Row(Modifier.padding(16.dp), verticalAlignment = Alignment.CenterVertically) {
                        Icon(page.icon, contentDescription = null, tint = MaterialTheme.colorScheme.primary)
                        Column(Modifier.padding(start = 16.dp)) {
                            Text(page.title, style = MaterialTheme.typography.titleMedium)
                            Text(page.hint, style = MaterialTheme.typography.bodySmall)
                        }
                    }
                }
            }
            val rooms = lookups?.coldRooms.orEmpty()
            if (rooms.isNotEmpty()) {
                item { Text("Cold room stock", style = MaterialTheme.typography.titleMedium, modifier = Modifier.padding(top = 12.dp)) }
                items(rooms) { room ->
                    // One line per animal type with stock; goat always shows, as before animal types.
                    val lines = room.stock.filter { (animal, s) -> animal == "goat" || s.carcass != 0.0 || s.tripe != 0.0 || s.head != 0.0 }
                    Card(Modifier.fillMaxWidth()) {
                        Column(Modifier.padding(14.dp)) {
                            Text(room.name, style = MaterialTheme.typography.titleSmall)
                            if (lines.isEmpty()) {
                                Text("No stock", style = MaterialTheme.typography.bodySmall)
                            }
                            lines.forEach { (animal, s) ->
                                Text(
                                    "${lookups?.animalName(animal) ?: animal}: carcass ${fm(s.carcass)} kg · tripe ${fm(s.tripe)} kg · heads ${fm(s.head)}",
                                    style = MaterialTheme.typography.bodySmall,
                                )
                            }
                        }
                    }
                }
            }
            lookupsError?.let { item { Message(it, isError = true) } }
        }
    }
}
