package com.meatmanager.butchery.ui.theme

import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

private val Light = lightColorScheme(
    primary = Color(0xFF8E2C2C),
    onPrimary = Color.White,
    primaryContainer = Color(0xFFFFDAD5),
    onPrimaryContainer = Color(0xFF3B0907),
    secondary = Color(0xFF2A78D6),
    onSecondary = Color.White,
    secondaryContainer = Color(0xFFD6E3FF),
    onSecondaryContainer = Color(0xFF001B3E),
    tertiary = Color(0xFF2E7D4F),
    onTertiary = Color.White,
    tertiaryContainer = Color(0xFFB2F1C6),
    onTertiaryContainer = Color(0xFF00210F),
    error = Color(0xFFB3261E),
    // A light grey page with white cards (raised cards use surfaceContainerLow), in neutral greys
    // without Material's default lavender tint.
    background = Color(0xFFF4F5F7),
    onBackground = Color(0xFF1C1B1B),
    surface = Color(0xFFF4F5F7),
    onSurface = Color(0xFF1C1B1B),
    surfaceVariant = Color(0xFFEEEEEE),
    onSurfaceVariant = Color(0xFF5F5E5E),
    surfaceContainerLowest = Color(0xFFFFFFFF),
    surfaceContainerLow = Color(0xFFFFFFFF),
    surfaceContainer = Color(0xFFFFFFFF),
    surfaceContainerHigh = Color(0xFFECECEC),
    surfaceContainerHighest = Color(0xFFE6E6E6),
    outline = Color(0xFF8A8888),
    outlineVariant = Color(0xFFDDDBDB),
)

private val Dark = darkColorScheme(
    primary = Color(0xFFFFB4A9),
    onPrimary = Color(0xFF561E19),
    primaryContainer = Color(0xFF73332D),
    onPrimaryContainer = Color(0xFFFFDAD5),
    secondary = Color(0xFF9CCAFF),
    onSecondary = Color(0xFF003063),
    secondaryContainer = Color(0xFF00468C),
    onSecondaryContainer = Color(0xFFD6E3FF),
    tertiary = Color(0xFF8FD6A8),
    onTertiary = Color(0xFF00391C),
    tertiaryContainer = Color(0xFF13522D),
    onTertiaryContainer = Color(0xFFB2F1C6),
    background = Color(0xFF121212),
    onBackground = Color(0xFFE6E1E1),
    surface = Color(0xFF121212),
    onSurface = Color(0xFFE6E1E1),
    surfaceVariant = Color(0xFF2B2A2A),
    onSurfaceVariant = Color(0xFFC4C0C0),
    surfaceContainerLowest = Color(0xFF0F0E0E),
    surfaceContainerLow = Color(0xFF1E1E1E),
    surfaceContainer = Color(0xFF1E1E1E),
    surfaceContainerHigh = Color(0xFF2B2A2A),
    surfaceContainerHighest = Color(0xFF363434),
    outline = Color(0xFF8E8A8A),
    outlineVariant = Color(0xFF444141),
)

/** Material 3 theme with the app's own colours (red, blue and green), the same on every phone. */
@Composable
fun ButcheryTheme(content: @Composable () -> Unit) {
    MaterialTheme(colorScheme = if (isSystemInDarkTheme()) Dark else Light, content = content)
}
