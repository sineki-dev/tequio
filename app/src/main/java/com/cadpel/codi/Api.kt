package com.cadpel.codi

import android.content.Context
import org.json.JSONObject
import java.net.HttpURLConnection
import java.net.URL

/**
 * Único camino de la app al servidor. El teléfono nunca tiene llaves de Pey (A4): sólo su token,
 * que el servidor puede matar (A3). Códigos del protocolo (motor §3):
 * 401 entra otra vez (sin borrar nada) · 403 «eso lo hace el dueño» · 423 ya no perteneces
 * (borra lo local callado) · 426 freno de versión. El lector de JSON ignora campos que no conoce (A2).
 */
class Api(private val ctx: Context) {

    class Error(val codigo: Int, mensaje: String) : Exception(mensaje)

    private val prefs get() = ctx.getSharedPreferences("sesion", Context.MODE_PRIVATE)

    var token: String?
        get() = prefs.getString("token", null)
        set(v) { prefs.edit().apply { if (v == null) remove("token") else putString("token", v) }.apply() }

    /** Llamada bloqueante: correrla fuera del hilo principal. */
    fun llamar(ruta: String, cuerpo: JSONObject? = null): JSONObject {
        val con = URL(API_URL + ruta).openConnection() as HttpURLConnection
        try {
            con.connectTimeout = 10_000
            con.readTimeout = 20_000
            con.setRequestProperty("Accept", "application/json")
            con.setRequestProperty("X-App-Version", BuildConfigVersion.CODIGO.toString())
            token?.let { con.setRequestProperty("Authorization", "Bearer $it") }
            if (cuerpo != null) {
                con.requestMethod = "POST"
                con.doOutput = true
                con.setRequestProperty("Content-Type", "application/json")
                con.outputStream.use { it.write(cuerpo.toString().toByteArray()) }
            }
            val codigo = con.responseCode
            val texto = (if (codigo in 200..299) con.inputStream else con.errorStream)?.bufferedReader()?.use { it.readText() } ?: ""
            val json = runCatching { JSONObject(texto) }.getOrDefault(JSONObject())
            if (codigo == 423) { BaseLocal(ctx).borrarTodoCallado(); token = null }
            if (codigo == 401) token = null
            if (codigo !in 200..299 || !json.optBoolean("ok", false)) {
                val porOmision = when (codigo) {
                    403 -> "Eso lo hace el dueño."                                   // no se reintenta
                    409 -> "Otro aparato empezó de cero. Revisa antes de seguir."     // sincronía (aún sin tablas que viajen)
                    410 -> "El servidor perdió el rastro; se vuelve a subir todo."
                    426 -> "Hay que actualizar Codi para seguir."                    // freno de emergencia
                    else -> "No hubo conexión. Intenta otra vez."
                }
                throw Error(codigo, json.optString("error", porOmision).ifEmpty { porOmision })
            }
            return json
        } finally {
            con.disconnect()
        }
    }
}

/** La versión del paquete, a mano para no depender de BuildConfig (ACT-07: debe decir lo mismo que build.gradle.kts). */
object BuildConfigVersion {
    const val CODIGO = 1
    const val NOMBRE = "0.1"
}
