package com.cadpel.codi

import android.content.Context
import java.net.HttpURLConnection
import java.net.URL
import java.util.UUID
import org.json.JSONObject

/**
 * Paracaídas (MOTOR.md §6). Android no deja leer los registros de otra app: si la app se cae,
 * guardamos la traza y la mandamos a la ruta `fallo` en la siguiente apertura.
 *
 * Ya está conectado en App.kt (la clase Application): instala el paracaídas y manda lo pendiente.
 *
 * Regla: nada de segundo plano (trabajos, notificaciones, permisos) puede tirar la app;
 * siempre en try/catch con seguro { … } y la app sigue sin ello.
 */
object Paracaidas {
    private const val PREFS = "paracaidas"
    private const val MAX = 6000

    fun instalar(ctx: Context) {
        val app = ctx.applicationContext
        val anterior = Thread.getDefaultUncaughtExceptionHandler()
        Thread.setDefaultUncaughtExceptionHandler { hilo, error ->
            try {
                val traza = (BuildConfig.VERSION_CODE.toString() + "\n" + error.stackTraceToString()).take(MAX)
                app.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().putString("traza", traza).commit()
            } catch (_: Throwable) { }
            anterior?.uncaughtException(hilo, error)
        }
    }

    fun pendiente(ctx: Context): String? = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).getString("traza", null)

    fun olvidar(ctx: Context) { ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE).edit().remove("traza").apply() }

    /**
     * Identificador de esta instalación: un uid al azar que nace con la app y muere al desinstalarla.
     * No es un dato del aparato ni de la persona; sirve para saber si un fallo se repite en el mismo teléfono.
     */
    fun aparato(ctx: Context): String {
        val prefs = ctx.getSharedPreferences(PREFS, Context.MODE_PRIVATE)
        prefs.getString("aparato", null)?.let { return it }
        val nuevo = UUID.randomUUID().toString()
        prefs.edit().putString("aparato", nuevo).apply()
        return nuevo
    }

    /**
     * Manda la traza guardada a la ruta `fallo`, en otro hilo y sin poder tirar la app.
     * La olvida si el servidor la recibió o si la rechazó de forma definitiva (4xx que no sea 429):
     * un error definitivo no se reintenta para siempre. Sin red o con 5xx, espera a la siguiente apertura.
     */
    fun enviarPendiente(ctx: Context, urlFallo: String) {
        val app = ctx.applicationContext
        val traza = pendiente(app) ?: return
        Thread {
            seguro {
                val con = URL(urlFallo).openConnection() as HttpURLConnection
                try {
                    con.requestMethod = "POST"
                    con.doOutput = true
                    con.connectTimeout = 8000
                    con.readTimeout = 8000
                    con.setRequestProperty("Content-Type", "application/json; charset=utf-8")
                    val cuerpo = JSONObject()
                        .put("version", BuildConfig.VERSION_CODE)
                        .put("aparato", aparato(app))
                        .put("traza", traza)
                        .toString()
                    con.outputStream.use { it.write(cuerpo.toByteArray(Charsets.UTF_8)) }
                    val codigo = con.responseCode
                    if (codigo in 200..299 || (codigo in 400..499 && codigo != 429)) olvidar(app)
                } finally {
                    con.disconnect()
                }
            }
        }.start()
    }
}

/** Corre algo que no es esencial sin poder tirar la app. */
inline fun seguro(bloque: () -> Unit) {
    try { bloque() } catch (_: Throwable) { }
}
