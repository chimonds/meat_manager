package com.meatmanager.butchery

import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Surface
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import androidx.lifecycle.viewmodel.compose.viewModel
import androidx.navigation.compose.NavHost
import androidx.navigation.compose.composable
import androidx.navigation.compose.rememberNavController
import com.meatmanager.butchery.data.User
import com.meatmanager.butchery.ui.AppViewModel
import com.meatmanager.butchery.ui.Session
import com.meatmanager.butchery.ui.screens.ChecklistScreen
import com.meatmanager.butchery.ui.screens.CustomerDetailScreen
import com.meatmanager.butchery.ui.screens.CustomersScreen
import com.meatmanager.butchery.ui.screens.FeesScreen
import com.meatmanager.butchery.ui.screens.HomeScreen
import com.meatmanager.butchery.ui.screens.LoginScreen
import com.meatmanager.butchery.ui.screens.PaymentsScreen
import com.meatmanager.butchery.ui.screens.ReceivingScreen
import com.meatmanager.butchery.ui.screens.SalesScreen
import com.meatmanager.butchery.ui.screens.SlaughterScreen
import com.meatmanager.butchery.ui.theme.ButcheryTheme

class MainActivity : ComponentActivity() {
    override fun onCreate(savedInstanceState: Bundle?) {
        super.onCreate(savedInstanceState)
        enableEdgeToEdge()
        setContent {
            ButcheryTheme {
                Surface(Modifier.fillMaxSize()) {
                    val vm: AppViewModel = viewModel()
                    val session by vm.session.collectAsStateWithLifecycle()
                    when (val s = session) {
                        Session.Loading -> Box(Modifier.fillMaxSize(), contentAlignment = Alignment.Center) { CircularProgressIndicator() }
                        Session.SignedOut -> LoginScreen(vm)
                        is Session.SignedIn -> AppNav(vm, s.user)
                    }
                }
            }
        }
    }
}

@Composable
private fun AppNav(vm: AppViewModel, user: User) {
    val nav = rememberNavController()
    val back: () -> Unit = { nav.popBackStack() }
    NavHost(nav, startDestination = "home") {
        composable("home") { HomeScreen(vm, user) { nav.navigate(it) } }
        composable("receiving") { ReceivingScreen(vm, user, back) }
        composable("slaughter") { SlaughterScreen(vm, user, back) }
        composable("sales") { SalesScreen(vm, user, back) }
        composable("payments") { PaymentsScreen(vm, user, back) }
        composable("customers") { CustomersScreen(vm, user, back) { id -> nav.navigate("customers/$id") } }
        composable("customers/{id}") { entry -> CustomerDetailScreen(vm, entry.arguments?.getString("id").orEmpty(), back) }
        composable("checklist") { ChecklistScreen(vm, user, back) }
        composable("fees") { FeesScreen(vm, user, back) }
    }
}
