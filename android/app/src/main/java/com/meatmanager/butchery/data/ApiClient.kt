package com.meatmanager.butchery.data

import kotlinx.serialization.json.Json
import okhttp3.MediaType.Companion.toMediaType
import okhttp3.OkHttpClient
import retrofit2.HttpException
import retrofit2.Retrofit
import retrofit2.converter.kotlinx.serialization.asConverterFactory
import java.io.IOException
import java.util.concurrent.TimeUnit

/** An error to show the user, with the HTTP status (0 when the server could not be reached). */
class ApiException(message: String, val status: Int) : Exception(message)

object ApiClient {
    val json = Json {
        ignoreUnknownKeys = true
        explicitNulls = false
        coerceInputValues = true
        encodeDefaults = true
    }

    /** Builds the API for a server such as "http://192.168.1.20:8000"; [token] is sent on every request. */
    fun create(serverUrl: String, token: () -> String?): ApiService {
        val http = OkHttpClient.Builder()
            .connectTimeout(15, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .addInterceptor { chain ->
                // The language matters before sign-in (error messages); afterwards the account's choice wins.
                val request = chain.request().newBuilder().header("Accept", "application/json")
                    .header("Accept-Language", I18n.locale)
                token()?.let { request.header("Authorization", "Bearer $it") }
                chain.proceed(request.build())
            }
            .build()

        return Retrofit.Builder()
            .baseUrl(serverUrl.trimEnd('/') + "/api/v1/")
            .client(http)
            .addConverterFactory(json.asConverterFactory("application/json".toMediaType()))
            .build()
            .create(ApiService::class.java)
    }

    /** Runs a call and turns failures into an [ApiException] with a message fit for the screen. */
    suspend fun <T> call(block: suspend () -> T): Result<T> = try {
        Result.success(block())
    } catch (e: HttpException) {
        Result.failure(ApiException(messageOf(e), e.code()))
    } catch (e: IOException) {
        Result.failure(ApiException(t("Cannot reach the server. Check your connection and the server address."), 0))
    } catch (e: IllegalArgumentException) {
        Result.failure(ApiException(t("The server address is not valid."), 0))
    }

    private fun messageOf(e: HttpException): String {
        val body = e.response()?.errorBody()?.string().orEmpty()
        val parsed = runCatching { json.decodeFromString(ErrorBody.serializer(), body) }.getOrNull()
        // For validation errors, the first field message reads better than Laravel's summary.
        return parsed?.errors?.values?.firstOrNull()?.firstOrNull()
            ?: parsed?.message?.takeIf { it.isNotBlank() }
            ?: when (e.code()) {
                401 -> t("Please sign in again.")
                403 -> t("Your role does not allow this.")
                404 -> t("Not found on the server. Check the server address.")
                else -> t("The server had a problem (:code). Try again.", "code" to e.code())
            }
    }
}
