package com.meatmanager.butchery.data

import okhttp3.ResponseBody
import retrofit2.http.Body
import retrofit2.http.DELETE
import retrofit2.http.GET
import retrofit2.http.POST
import retrofit2.http.PUT
import retrofit2.http.Path
import retrofit2.http.Query
import retrofit2.http.Url

/** The Laravel app's /api/v1 endpoints. */
interface ApiService {
    /** Name, description and logo (public). */
    @GET("brand")
    suspend fun brand(): Brand

    /** Any file on the server, such as the logo. */
    @GET
    suspend fun download(@Url url: String): ResponseBody

    /** Wording changed on the web Translations page (public). */
    @GET("translations/{locale}")
    suspend fun translations(@Path("locale") locale: String): TranslationOverrides

    @POST("auth/login")
    suspend fun login(@Body body: LoginRequest): LoginResponse

    @GET("auth/me")
    suspend fun me(): User

    @POST("auth/logout")
    suspend fun logout(): OkResponse

    @PUT("me/locale")
    suspend fun setLocale(@Body body: LocaleRequest): OkResponse

    @GET("lookups")
    suspend fun lookups(): Lookups

    /** The home screen's figures for one working date. */
    @GET("dashboard")
    suspend fun dashboard(@Query("date") date: String): Dashboard

    @GET("deliveries")
    suspend fun deliveries(@Query("date") date: String): List<Lot>

    @POST("deliveries")
    suspend fun receive(@Body body: NewDelivery): Lot

    @PUT("deliveries/{id}")
    suspend fun updateDelivery(@Path("id") id: String, @Body body: UpdateDelivery): Lot

    @GET("slaughters")
    suspend fun slaughters(@Query("date") date: String): List<Slaughter>

    @GET("slaughters/animals")
    suspend fun waitingAnimals(@Query("q") query: String? = null): List<WaitingAnimal>

    @POST("slaughters")
    suspend fun slaughter(@Body body: NewSlaughter): Slaughter

    @GET("sales")
    suspend fun sales(@Query("date") date: String): List<Sale>

    @POST("sales")
    suspend fun sell(@Body body: NewSale): Sale

    /** Animals that can be sold alive (not slaughtered or sold yet), of one animal type or (null) of every type. */
    @GET("sales/live-animals")
    suspend fun liveAnimals(@Query("animal") animal: String? = null): List<WaitingAnimal>

    @GET("payments")
    suspend fun payments(@Query("date") date: String): List<Payment>

    @POST("payments")
    suspend fun pay(@Body body: NewPayment): Payment

    @GET("customers/{id}")
    suspend fun customer(@Path("id") id: String): CustomerDetail

    @POST("customers")
    suspend fun addCustomer(@Body body: NewCustomer): Created

    @GET("checklist")
    suspend fun checklist(@Query("date") date: String): Checklist

    @PUT("checklist/{date}/{item}")
    suspend fun tick(@Path("date") date: String, @Path("item") item: String): OkResponse

    @DELETE("checklist/{date}/{item}")
    suspend fun untick(@Path("date") date: String, @Path("item") item: String): OkResponse

    @GET("fees")
    suspend fun fees(): FeeSummary

    @POST("fees/pay")
    suspend fun payFees(@Body body: NewFeePayment): Created

    @DELETE("fees/payments/{id}")
    suspend fun undoFeePayment(@Path("id") id: String): OkResponse
}
