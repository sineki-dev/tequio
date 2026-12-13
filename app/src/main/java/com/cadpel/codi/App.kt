package com.cadpel.codi

import android.app.Application

/**
 * Dirección de la API de esta app, con diagonal al final. Es la misma de
 * motor.json → lanzamiento.url_api. Mientras diga «ejemplo.com», lanzar.py no deja lanzar.
 */
const val API_URL = "https://tequio.fulldi.com/api/"

/**
 * Arranque de la app. Se registra en el manifiesto:
 *   <application android:name=".App" …>      y el permiso android.permission.INTERNET
 *
 * Lo primero que corre es el paracaídas, para que cualquier caída posterior deje su traza;
 * lo segundo, mandar la traza de la caída anterior, si hubo.
 */
class App : Application() {
    override fun onCreate() {
        super.onCreate()
        Paracaidas.instalar(this)
        seguro { Paracaidas.enviarPendiente(this, API_URL + "fallo.php") }
    }
}
