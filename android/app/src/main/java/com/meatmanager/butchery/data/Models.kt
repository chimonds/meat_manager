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
) {
    fun canView(section: String) = admin || perms[section] == "view" || perms[section] == "add"
    fun canAdd(section: String) = admin || perms[section] == "add"
}

@Serializable
data class OkResponse(val ok: Boolean = true)

@Serializable
data class ErrorBody(val message: String? = null, val errors: Map<String, List<String>>? = null)

@Serializable
data class Lookups(
    val today: String = "",
    val items: List<String> = emptyList(),
    val paymentMethods: List<String> = emptyList(),
    val coldRooms: List<ColdRoom> = emptyList(),
    val reps: List<Rep> = emptyList(),
    val customers: List<Customer> = emptyList(),
    val walkInPrices: Map<String, Double?> = emptyMap(),
    val suppliers: List<String> = emptyList(),
)

@Serializable
data class ColdRoom(val id: String, val name: String, val stock: Stock? = null)

@Serializable
data class Stock(
    @SerialName("Carcass") val carcass: Double = 0.0,
    @SerialName("Tripe") val tripe: Double = 0.0,
    @SerialName("Head") val head: Double = 0.0,
) {
    /** Stock of a tracked item, or null for items that are not counted (Skin, Other). */
    fun of(item: String): Double? = when (item) {
        "Carcass" -> carcass
        "Tripe" -> tripe
        "Head" -> head
        else -> null
    }
}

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
    val prices: Map<String, Double?> = emptyMap(),
)

// Receiving

@Serializable
data class Lot(
    val id: String,
    val date: String = "",
    val code: String = "",
    val supplier: String = "",
    val count: Int = 0,
    val liveKg: Double = 0.0,
    val cost: Double = 0.0,
    val tags: List<String>? = null,
    val by: String = "",
)

@Serializable
data class NewGoat(val tag: String, val weight: Double, val gender: String, val condition: String)

@Serializable
data class NewDelivery(val date: String, val supplier: String, val cost: Double?, val goats: List<NewGoat>)

// Slaughter

@Serializable
data class Goat(
    val lot: String,
    val idx: Int,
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
)

// Sales and payments

@Serializable
data class Sale(
    val id: String,
    val date: String = "",
    val cust: String = "",
    val rep: String = "",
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
    val item: String,
    val unit: String?,
    val qty: Double,
    val paid: Double?,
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
    val prices: Map<String, Double?> = emptyMap(),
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
