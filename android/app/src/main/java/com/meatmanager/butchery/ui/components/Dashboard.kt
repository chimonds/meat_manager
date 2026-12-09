package com.meatmanager.butchery.ui.components

import androidx.compose.foundation.Canvas
import androidx.compose.foundation.background
import androidx.compose.foundation.gestures.detectHorizontalDragGestures
import androidx.compose.foundation.gestures.detectTapGestures
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.material3.ElevatedCard
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.HorizontalDivider
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.geometry.Offset
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.Path
import androidx.compose.ui.graphics.StrokeCap
import androidx.compose.ui.graphics.StrokeJoin
import androidx.compose.ui.graphics.drawscope.Stroke
import androidx.compose.ui.input.pointer.pointerInput
import androidx.compose.ui.semantics.contentDescription
import androidx.compose.ui.semantics.heading
import androidx.compose.ui.semantics.semantics
import androidx.compose.ui.text.drawText
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.rememberTextMeasurer
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.Density
import androidx.compose.ui.unit.dp
import com.meatmanager.butchery.data.ColdRoom
import com.meatmanager.butchery.data.DaySales
import com.meatmanager.butchery.data.I18n
import com.meatmanager.butchery.data.t
import java.time.LocalDate
import java.time.format.DateTimeFormatter
import kotlin.math.ceil
import kotlin.math.log10
import kotlin.math.pow
import kotlin.math.roundToInt

/*
 * The home screen dashboard, in Material 3: raised white cards on a light grey page, colours from
 * the theme's roles and the type scale
 * (headline for figures, title for card titles, label for captions).
 */

/**
 * Colours of the two series the charts show, the same in both charts: Sales in a soft coral red,
 * money received in a soft blue. Stepped for each mode and checked to stay apart for colour-blind readers.
 */
@Composable
private fun salesColor() = if (isSystemInDarkTheme()) Color(0xFFE0645A) else Color(0xFFEF7C72)

@Composable
private fun receivedColor() = if (isSystemInDarkTheme()) Color(0xFF338CED) else Color(0xFF6AA8F0)

/** A section title above a group of cards. */
@Composable
fun SectionHeader(text: String, modifier: Modifier = Modifier) {
    Text(
        text,
        style = MaterialTheme.typography.titleMedium,
        color = MaterialTheme.colorScheme.onSurface,
        modifier = modifier.padding(top = 8.dp, bottom = 2.dp).semantics { heading() },
    )
}

/** One figure: what it counts, over the value in headline type. */
@Composable
fun StatCard(value: String, label: String, modifier: Modifier = Modifier) {
    ElevatedCard(modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
            Text(label, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant)
            Text(value, style = MaterialTheme.typography.headlineMedium, maxLines = 1, overflow = TextOverflow.Ellipsis)
        }
    }
}

/** A filled card holding a titled block of the dashboard. */
@Composable
private fun DashboardCard(title: String, subtitle: String? = null, content: @Composable () -> Unit) {
    ElevatedCard(Modifier.fillMaxWidth()) {
        Column(Modifier.padding(16.dp)) {
            Text(title, style = MaterialTheme.typography.titleMedium)
            subtitle?.let { Text(it, style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant) }
            content()
        }
    }
}

/** One stock figure: the amount over what it is. */
@Composable
private fun StockFigure(value: String, label: String, modifier: Modifier) {
    Column(modifier) {
        Text(value, style = MaterialTheme.typography.titleMedium)
        Text(label, style = MaterialTheme.typography.labelMedium, color = MaterialTheme.colorScheme.onSurfaceVariant)
    }
}

/**
 * A cold room's stock: for each animal type with stock (goat always, as before animal types),
 * carcass and tripe in kg, and heads and skins counted.
 */
@Composable
fun ColdRoomCard(room: ColdRoom, animalName: (String) -> String) {
    val lines = room.stock.filter { (animal, s) -> animal == "goat" || s.carcass != 0.0 || s.tripe != 0.0 || s.head != 0.0 || s.skin != 0.0 }
    DashboardCard(room.name) {
        if (lines.isEmpty()) {
            Text(t("No stock"), style = MaterialTheme.typography.bodyMedium, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(top = 8.dp))
        }
        lines.entries.forEachIndexed { i, (animal, s) ->
            if (i > 0) {
                HorizontalDivider(Modifier.padding(top = 12.dp), color = MaterialTheme.colorScheme.outlineVariant)
            }
            Text(animalName(animal), style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.primary, modifier = Modifier.padding(top = 12.dp, bottom = 6.dp))
            Row(Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                StockFigure(fm(s.carcass) + " kg", t("Carcass"), Modifier.weight(1f))
                StockFigure(fm(s.tripe) + " kg", t("Tripe"), Modifier.weight(1f))
                StockFigure(fm(s.head), t("Heads"), Modifier.weight(1f))
                StockFigure(fm(s.skin), t("Skins"), Modifier.weight(1f))
            }
        }
    }
}

/** 12,400 as "12k", 1,250,000 as "1.3M", for the graph's axis. */
private fun compact(v: Double): String = when {
    v >= 1_000_000 -> f1(v / 1_000_000).removeSuffix(".0").removeSuffix(",0") + "M"
    v >= 1_000 -> f1(v / 1_000).removeSuffix(".0").removeSuffix(",0") + "k"
    else -> fm(v)
}

/** A round number at or above [v] (1, 2, 2.5 or 5 times a power of ten), so the top gridline reads well. */
private fun niceTop(v: Double): Double {
    if (v <= 0) return 1.0
    val power = 10.0.pow(ceil(log10(v)) - 1)
    return listOf(1.0, 2.0, 2.5, 5.0, 10.0).map { it * power }.first { it >= v }
}

/** Where the plot sits inside the canvas: room on the left for the axis numbers, below for the day names. */
private class PlotArea(density: Density, val width: Float, val height: Float, private val count: Int) {
    val left = with(density) { 40.dp.toPx() }
    val right = width - with(density) { 10.dp.toPx() }
    val top = with(density) { 10.dp.toPx() }
    val bottom = height - with(density) { 22.dp.toPx() }

    fun x(i: Int): Float = if (count <= 1) (left + right) / 2 else left + (right - left) * i / (count - 1)

    fun nearest(x: Float): Int = if (count <= 1) 0 else ((x - left) / (right - left) * (count - 1)).roundToInt().coerceIn(0, count - 1)
}

/**
 * Sales of each of the last seven days as a line. Tap or slide along it to read a day's total;
 * the last day (the working date) is shown until then.
 */
@Composable
fun SalesChart(days: List<DaySales>) {
    if (days.isEmpty()) return
    var selected by remember(days) { mutableIntStateOf(days.lastIndex) }
    val line = salesColor()
    val cardColor = CardDefaults.elevatedCardColors().containerColor
    val gridColor = MaterialTheme.colorScheme.outlineVariant
    val mutedText = MaterialTheme.colorScheme.onSurfaceVariant
    val strongText = MaterialTheme.colorScheme.onSurface
    val axisStyle = MaterialTheme.typography.labelSmall
    val measurer = rememberTextMeasurer()
    val dates = days.map { LocalDate.parse(it.date) }
    val dayName = DateTimeFormatter.ofPattern("EEE", I18n.javaLocale)
    val longDay = DateTimeFormatter.ofPattern("EEE d MMM", I18n.javaLocale)
    val top = niceTop(days.maxOf { it.total })
    val summary = days.indices.joinToString("; ") { "${dates[it].format(longDay)}: ${fm(days[it].total)}" }

    DashboardCard(t("Sales, last 7 days"), t("Total :amount", "amount" to fm(days.sumOf { it.total }))) {
        Row(Modifier.padding(top = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Box(Modifier.size(8.dp).background(line, CircleShape))
            Text(dates[selected].format(longDay), style = MaterialTheme.typography.bodyMedium, color = mutedText, modifier = Modifier.padding(horizontal = 8.dp))
            Text(fm(days[selected].total), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold)
        }
        Canvas(
            Modifier
                .fillMaxWidth()
                .height(170.dp)
                .padding(top = 8.dp)
                .semantics { contentDescription = t("Sales, last 7 days") + ". " + summary }
                .pointerInput(days) {
                    detectTapGestures { selected = PlotArea(this, size.width.toFloat(), size.height.toFloat(), days.size).nearest(it.x) }
                }
                .pointerInput(days) {
                    detectHorizontalDragGestures { change, _ ->
                        selected = PlotArea(this, size.width.toFloat(), size.height.toFloat(), days.size).nearest(change.position.x)
                    }
                },
        ) {
            val plot = PlotArea(this, size.width, size.height, days.size)
            val y = { v: Double -> plot.bottom - ((v / top) * (plot.bottom - plot.top)).toFloat() }
            val hairline = 1.dp.toPx()

            // Recessive gridlines at nothing, half and the top, numbered on the left.
            listOf(0.0, top / 2, top).forEach { v ->
                drawLine(gridColor, Offset(plot.left, y(v)), Offset(plot.right, y(v)), hairline)
                val label = measurer.measure(compact(v), axisStyle.copy(color = mutedText))
                drawText(label, topLeft = Offset(plot.left - label.size.width - 6.dp.toPx(), y(v) - label.size.height / 2))
            }

            val points = days.indices.map { Offset(plot.x(it), y(days[it].total)) }
            val area = Path().apply {
                moveTo(points.first().x, plot.bottom)
                points.forEach { lineTo(it.x, it.y) }
                lineTo(points.last().x, plot.bottom)
                close()
            }
            drawPath(area, line.copy(alpha = 0.10f))
            val path = Path().apply {
                points.forEachIndexed { i, p -> if (i == 0) moveTo(p.x, p.y) else lineTo(p.x, p.y) }
            }
            drawPath(path, line, style = Stroke(width = 2.dp.toPx(), cap = StrokeCap.Round, join = StrokeJoin.Round))

            // The day being read: a crosshair, and a bigger marker.
            drawLine(gridColor, Offset(points[selected].x, plot.top), Offset(points[selected].x, plot.bottom), hairline)
            points.forEachIndexed { i, p ->
                val r = (if (i == selected) 6 else 4).dp.toPx()
                drawCircle(cardColor, r + 2.dp.toPx(), p)
                drawCircle(line, r, p)
            }

            days.indices.forEach { i ->
                val style = axisStyle.copy(color = if (i == selected) strongText else mutedText, fontWeight = if (i == selected) FontWeight.Bold else null)
                val label = measurer.measure(dates[i].format(dayName), style)
                drawText(label, topLeft = Offset(plot.x(i) - label.size.width / 2, plot.bottom + 6.dp.toPx()))
            }
        }
    }
}

/**
 * The working date's sales against the money received, as a pie with a legend giving each total
 * and its share, like the pie on the web customer statement. Money received can include
 * payments of older debts, so the two need not match.
 */
@Composable
fun MoneyPie(sales: Double?, received: Double?) {
    val slices = listOfNotNull(
        sales?.let { Triple(t("Sales"), it, salesColor()) },
        received?.let { Triple(t("Money received"), it, receivedColor()) },
    )
    if (slices.isEmpty()) return
    val total = slices.sumOf { it.second }
    val cardColor = CardDefaults.elevatedCardColors().containerColor
    val ringColor = MaterialTheme.colorScheme.outlineVariant
    val share = { v: Double -> if (total > 0) "${(v / total * 100).roundToInt()}%" else "–" }

    DashboardCard(t("Sales and money received")) {
        Row(Modifier.padding(top = 12.dp), verticalAlignment = Alignment.CenterVertically) {
            Canvas(
                Modifier.size(120.dp).semantics {
                    contentDescription = slices.joinToString("; ") { "${it.first}: ${fm(it.second)}, ${share(it.second)}" }
                },
            ) {
                if (total <= 0) {
                    drawCircle(ringColor, style = Stroke(width = 2.dp.toPx()))
                    return@Canvas
                }
                var start = -90f
                slices.forEach { (_, v, color) ->
                    val sweep = (v / total * 360).toFloat()
                    if (sweep > 0) {
                        drawArc(color, start, sweep, useCenter = true)
                        // A 2dp gap in the card's colour between the slices.
                        if (sweep < 360f) {
                            drawArc(cardColor, start, sweep, useCenter = true, style = Stroke(width = 2.dp.toPx(), join = StrokeJoin.Round))
                        }
                    }
                    start += sweep
                }
            }
            Column(Modifier.padding(start = 20.dp), verticalArrangement = Arrangement.spacedBy(12.dp)) {
                slices.forEach { (label, v, color) ->
                    Column {
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Box(Modifier.size(12.dp).background(color, CircleShape))
                            Text(label, style = MaterialTheme.typography.labelLarge, color = MaterialTheme.colorScheme.onSurfaceVariant, modifier = Modifier.padding(start = 8.dp))
                        }
                        Text(fm(v) + "  ·  " + share(v), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.SemiBold, modifier = Modifier.padding(start = 20.dp))
                    }
                }
                if (total <= 0) {
                    Text(t("No sales or money received on this day."), style = MaterialTheme.typography.bodySmall, color = MaterialTheme.colorScheme.onSurfaceVariant)
                }
            }
        }
    }
}
