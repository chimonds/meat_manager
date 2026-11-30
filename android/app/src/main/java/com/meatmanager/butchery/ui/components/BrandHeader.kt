package com.meatmanager.butchery.ui.components

import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.collectAsState
import androidx.compose.runtime.getValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.unit.dp
import androidx.compose.ui.unit.sp
import com.meatmanager.butchery.data.t
import com.meatmanager.butchery.ui.AppViewModel

/** The application's logo, name and description, as set on the web Settings page. */
@Composable
fun BrandHeader(vm: AppViewModel, modifier: Modifier = Modifier) {
    val brand by vm.brand.collectAsState()
    val logo by vm.logo.collectAsState()
    Row(modifier, horizontalArrangement = Arrangement.spacedBy(14.dp), verticalAlignment = Alignment.CenterVertically) {
        Box(
            Modifier.size(56.dp).clip(CircleShape).background(MaterialTheme.colorScheme.primaryContainer),
            contentAlignment = Alignment.Center,
        ) {
            val l = logo
            if (l != null) {
                Image(l, contentDescription = null, contentScale = ContentScale.Crop, modifier = Modifier.size(56.dp))
            } else {
                Text("🐐", fontSize = 28.sp)
            }
        }
        Column {
            Text(brand.name, style = MaterialTheme.typography.headlineSmall, color = MaterialTheme.colorScheme.primary)
            // A custom description is shown as typed; the standard one in the app's language.
            Text(brand.description.ifBlank { t("Receiving, slaughter, sales and payments") }, style = MaterialTheme.typography.bodyMedium)
        }
    }
}
