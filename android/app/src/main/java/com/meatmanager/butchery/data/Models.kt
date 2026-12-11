package com.meatmanager.butchery.data

import kotlinx.serialization.SerialName
import kotlinx.serialization.Serializable

/** Request and response shapes of the Laravel /api/v1 endpoints (see routes/api.php). */

@Serializable
data class LoginRequest(
    val email: String,
    val password: String,
    @SerialName("device_name") val deviceName: String,
)

@Serializable
data class LoginResponse(val token: String, val user: User)

/** The signed-in person. [perms] maps each page (section) to "none", "view" or "add". */
@Serializable
data class User(
    val id: String,
    val name: String,
    val email: String,
    val admin: Boolean = false,
    val manage: Boolean = false,
    val perms: Map<String, String> = emptyMap(),
    /** Language code chosen on the account, such as "en" or "sw". */
    val locale: String = "en",
) {
    fun canView(section: String) = admin || perms[section] == "view" || perms[section] == "add"
    fun canAdd(section: String) = admin || perms[section] == "add"
}

@Serializable
data class OkResponse(val ok: Boolean = true)

/**
 * The application's name, description and logo, set on the web Settings page.
 * [logo] is a path on the server ("/brand/logo?v=..."), or null for the standard goat.
 */
@Serializable
data class Brand(val name: String = "ButcheryPro", val description: String = "", val logo: String? = null, val version: Long = 0)

@Serializable
data class LocaleRequest(val locale: String)

/** Wording an administrator changed for a language: English text => new wording. */
@Serializable
data class TranslationOverrides(val locale: String = "en", val overrides: Map<String, String> = emptyMap())

@Serializable
data class ErrorBody(val message: String? = null, val errors: Map<String, List<String>>? = null)

@Serializable
data class Lookups(
    val today: String = "",
    val animals: List<AnimalType> = emptyList(),
    val items: List<String> = emptyList(),
    val paymentMethods: List<String> = emptyList(),
    val coldRooms: List<ColdRoom> = emptyList(),
    val reps: List<Rep> = emptyList(),
    val customers: List<Customer> = emptyList(),
    /** Animal type id → item → price. */
    val walkInPrices: Map<String, Map<String, Double?>> = emptyMap(),
    /** Id of the walk-in customers' price list, or "". */
    val walkInPriceList: String = "",
    /** The price lists this person's role may sell with. */
    val priceLists: List<PriceList> = emptyList(),
    val suppliers: List<String> = emptyList(),
    /** Active slaughter fee providers. */
    val providers: List<Provider> = emptyList(),
    /** Fee kind ("owner", "slaughter", "vet") → provider id on the latest slaughter. */
    val lastProviders: Map<String, String?> = emptyMap(),
) {
    fun animalName(id: String) = t(animals.firstOrNull { it.id == id }?.name ?: if (id == "goat") "Goat" else "Unknown")
}

/** Goat, sheep, cow, ...: each with its own slaughter limits. [tripeMax] and [minLive] null mean no limit. */
@Serializable
data class AnimalType(
    val id: String,
    val name: String,
    val carcassPct: Double = 60.0,
    val tripeMax: Double? = null,
    /** Lightest live weight (kg) that may be slaughtered. */
    val minLive: Double? = null,
    /** Slaughter fee per animal by kind: "owner", "slaughter", "vet". */
    val fees: Map<String, Double> = emptyMap(),
)

/** Someone paid a slaughter fee: [role] is "owner" (slaughter owner), "slaughter" (slaughter guy) or "vet". */
@Serializable
data class Provider(val id: String, val name: String, val role: String)

/** [stock]: animal type id → stock of that animal type's carcass, tripe, heads and skins. */
@Serializable
data class ColdRoom(val id: String, val name: String, val stock: Map<String, Stock> = emptyMap())

@Serializable
data class Stock(
    @SerialName("Carcass") val carcass: Double = 0.0,
    @SerialName("Tripe") val tripe: Double = 0.0,
    @SerialName("Head") val head: Double = 0.0,
    @SerialName("Skin") val skin: Double = 0.0,
) {
    /** Stock of a tracked item, or null for items that are not counted (Other). */
    fun of(item: String): Double? = when (item) {
        "Carcass" -> carcass
        "Tripe" -> tripe
        "Head" -> head
        "Skin" -> skin
        else -> null
    }
}

/** [prices]: animal type id → item → price. */
@Serializable
data class PriceList(val id: String, val name: String, val prices: Map<String, Map<String, Double?>> = emptyMap())

@Serializable
data class Rep(val id: String, val name: String, val coldRoom: String = "")

@Serializable
data class Customer(
    val id: String,
    val name: String,
    val phone: String = "",
    val rep: String = "",
    val balance: Double = 0.0,
    val creditLimit: Double? = null,
    /** False when switched off: nothing can be sold to them, though they can still pay. */
    val active: Boolean = true,
    /** Id of the customer's own price list, or "" for the walk-in list. */
    val priceList: String = "",
    /** Animal type id → item → price. */
    val prices: Map<String, Map<String, Double?>> = emptyMap(),
)

// Receiving

@Serializable
data class Lot(
    val id: String,
    val animal: String = "goat",
    val date: String = "",
    val code: String = "",
    val supplier: String = "",
    val count: Int = 0,
    val liveKg: Double = 0.0,
    val cost: Double = 0.0,
    val tags: List<String>? = null,
    val by: String = "",
    /** The animals delivered, with what became of each. */
    val animals: List<DeliveryAnimal> = emptyList(),
)

/** An animal of a delivery. [status] is "waiting", "slaughtered", "condemned" or "sold" (sold live; [slaughterDate] is then the sale date); [idx] is its position. */
@Serializable
data class DeliveryAnimal(
    val idx: Int,
    val tag: String,
    val weight: Double = 0.0,
    val gender: String? = null,
    val condition: String = "fit",
    val status: String = "waiting",
    val slaughterDate: String? = null,
    val carcassKg: Double? = null,
)

/** A delivery as edited: animals with [EditAnimal.idx] are existing ones, without it new ones. */
@Serializable
data class UpdateDelivery(val date: String, val supplier: String, val cost: Double?, val animals: List<EditAnimal>)

@Serializable
data class EditAnimal(val idx: Int?, val tag: String, val weight: Double, val gender: String, val condition: String)

@Serializable
data class NewAnimal(val tag: String, val weight: Double, val gender: String, val condition: String)

/** A delivery is of one animal type. */
@Serializable
data class NewDelivery(val date: String, val animal: String, val supplier: String, val cost: Double?, val animals: List<NewAnimal>)

// Slaughter

/** An animal from a delivery, as offered for slaughter. */
@Serializable
data class WaitingAnimal(
    val lot: String,
    val idx: Int,
    val animal: String = "goat",
    val tag: String,
    val gender: String? = null,
    val liveKg: Double = 0.0,
    val lotCode: String = "",
    val supplier: String = "",
    val received: String = "",
    val status: String = "fit",
)

@Serializable
data class Slaughter(
    val id: String,
    val animal: String = "goat",
    val date: String = "",
    val tag: String = "",
    val liveKg: Double = 0.0,
    val carcassKg: Double = 0.0,
    val tripeKg: Double = 0.0,
    val condemned: Boolean = false,
    val cr: String = "",
    val by: String = "",
)

@Serializable
data class NewSlaughter(
    val date: String,
    val lot: String,
    val idx: Int,
    val liveKg: Double?,
    val condemned: Boolean,
    val carcassKg: Double?,
    val tripeKg: Double?,
    val coldRoom: String?,
    /** Providers who did the work; each is owed the fee of this animal type. */
    val owner: String?,
    val slaughterer: String?,
    val vet: String?,
)

// Sales and payments

@Serializable
data class Sale(
    val id: String,
    val date: String = "",
    val cust: String = "",
    val rep: String = "",
    val animal: String = "goat",
    val item: String = "",
    val qty: Double = 0.0,
    val unit: String = "",
    val price: Double = 0.0,
    val total: Double = 0.0,
    val paid: Double = 0.0,
    val by: String = "",
)

@Serializable
data class NewSale(
    val date: String,
    val customer: String?,
    val newCustomer: String?,
    val rep: String?,
    val animal: String,
    val item: String,
    val unit: String?,
    val qty: Double,
    val paid: Double?,
    /** The price list the sale is priced from; null for animals sold alive. */
    val priceList: String? = null,
    /** Item "Live": the delivery, the positions of the animals sold, and the price agreed for all of them. */
    val lot: String? = null,
    val animals: List<Int>? = null,
    val agreedPrice: Double? = null,
)

@Serializable
data class Payment(
    val id: String,
    val date: String = "",
    val cust: String = "",
    val amount: Double = 0.0,
    val method: String = "",
    val note: String = "",
    val by: String = "",
    val balanceAfter: Double? = null,
)

@Serializable
data class NewPayment(val date: String, val customer: String, val amount: Double, val method: String, val note: String)

// Customers

@Serializable
data class CustomerDetail(
    val id: String,
    val name: String,
    val phone: String = "",
    val rep: String = "",
    val ob: Double? = null,
    val climit: Double? = null,
    val balance: Double = 0.0,
    val prices: Map<String, Map<String, Double?>> = emptyMap(),
    val recentSales: List<Sale> = emptyList(),
    val recentPayments: List<Payment> = emptyList(),
)

@Serializable
data class NewCustomer(
    val name: String,
    val phone: String,
    val rep: String,
    val openingBalance: Double,
    val creditLimit: Double?,
)

@Serializable
data class Created(val id: String)

// Checklist

@Serializable
data class Checklist(val date: String = "", val items: List<CheckItem> = emptyList())

@Serializable
data class CheckItem(
    val id: String,
    val name: String,
    @SerialName("when") val slot: String = "Anytime",
    val doneBy: String? = null,
    val doneAt: Long? = null,
)

// Slaughter fees

/** What the app needs to pay providers: each one's unpaid fees, and the latest payments. */
@Serializable
data class FeeSummary(
    val owed: Double = 0.0,
    /** Unpaid fees with no provider chosen (fix them by editing the slaughter on the web). */
    val unassigned: Int = 0,
    val providers: List<ProviderOwed> = emptyList(),
    val payments: List<FeePayment> = emptyList(),
)

@Serializable
data class ProviderOwed(
    val id: String,
    val name: String,
    /** "owner" (slaughter owner), "slaughter" (slaughter guy) or "vet". */
    val role: String,
    val phone: String = "",
    val active: Boolean = true,
    val owed: Double = 0.0,
    val paid: Double = 0.0,
    /** Unpaid, oldest first. */
    val fees: List<FeeItem> = emptyList(),
)

@Serializable
data class FeeItem(val id: String, val date: String = "", val animal: String = "goat", val tag: String = "", val kind: String = "", val amount: Double = 0.0)

@Serializable
data class FeePayment(
    val id: String,
    val provider: String = "",
    val date: String = "",
    val amount: Double = 0.0,
    val method: String = "",
    val note: String = "",
    val by: String = "",
)

@Serializable
data class NewFeePayment(val provider: String, val fees: List<String>, val date: String, val method: String, val note: String)

/**
 * The home screen's figures for one working date. Each is null when the person's role
 * cannot see the page it comes from. [waiting] counts every animal not slaughtered or sold yet.
 */
@Serializable
data class Dashboard(
    val date: String,
    val received: Int? = null,
    val slaughtered: Int? = null,
    val condemned: Int? = null,
    val waiting: Int? = null,
    val salesTotal: Double? = null,
    val salesPaid: Double? = null,
    /** Sales total of each of the seven days up to [date], oldest first. */
    val salesByDay: List<DaySales>? = null,
    val payments: Double? = null,
    val owed: Double? = null,
)

@Serializable
data class DaySales(val date: String, val total: Double)
