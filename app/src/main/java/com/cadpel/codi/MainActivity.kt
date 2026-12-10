package com.cadpel.codi

import android.app.Activity
import android.graphics.BitmapFactory
import android.os.Bundle
import android.os.Handler
import android.os.Looper
import android.text.InputType
import android.util.Base64
import android.view.View
import android.widget.Button
import android.widget.EditText
import android.widget.ImageView
import android.widget.LinearLayout
import android.widget.RadioButton
import android.widget.RadioGroup
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import org.json.JSONObject
import java.text.NumberFormat
import java.util.Locale
import java.util.UUID
import java.util.concurrent.Executors

/**
 * Esqueleto de la app: entrar, cobrar (QR o al celular), ver el cobro hasta que se pague y la
 * lista de cobros. Cobrar con CoDi necesita red por naturaleza; la lista se guarda para verse sin red.
 * Las pantallas se arman en código para no depender de librerías; se cambian por vistas propias
 * cuando el diseño esté decidido (FALTANTES).
 */
class MainActivity : Activity() {

    private lateinit var api: Api
    private val hilo = Executors.newSingleThreadExecutor()
    private val principal = Handler(Looper.getMainLooper())
    private lateinit var raiz: LinearLayout
    private var sondeo: Runnable? = null
    private val pesos = NumberFormat.getCurrencyInstance(Locale("es", "MX"))

    override fun onCreate(estado: Bundle?) {
        super.onCreate(estado)
        api = Api(this)
        raiz = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(48, 64, 48, 48) }
        setContentView(ScrollView(this).apply { addView(raiz) })
        if (api.token == null) pantallaEntrar() else pantallaCobrar()
    }

    override fun onDestroy() {
        sondeo?.let { principal.removeCallbacks(it) }
        hilo.shutdown()
        super.onDestroy()
    }

    /** Corre en segundo plano y vuelve al hilo principal; ningún error tumba la app. */
    private fun enFondo(trabajo: () -> JSONObject, listo: (JSONObject) -> Unit) {
        hilo.execute {
            try {
                val r = trabajo()
                principal.post { listo(r) }
            } catch (e: Api.Error) {
                principal.post {
                    Toast.makeText(this, e.message, Toast.LENGTH_LONG).show()
                    if (e.codigo == 401 || e.codigo == 423) pantallaEntrar()
                }
            } catch (e: Exception) {
                principal.post { Toast.makeText(this, "No hubo conexión. Intenta otra vez.", Toast.LENGTH_LONG).show() }
            }
        }
    }

    private fun limpiar(titulo: String) {
        sondeo?.let { principal.removeCallbacks(it) }
        raiz.removeAllViews()
        raiz.addView(TextView(this).apply { text = titulo; textSize = 24f; setPadding(0, 0, 0, 24) })
    }

    private fun campo(pista: String, tipo: Int = InputType.TYPE_CLASS_TEXT) =
        EditText(this).apply { hint = pista; inputType = tipo }.also { raiz.addView(it) }

    private fun boton(texto: String, accion: () -> Unit) =
        Button(this).apply { text = texto; setOnClickListener { accion() } }.also { raiz.addView(it) }

    private fun pantallaEntrar() {
        limpiar("Codi")
        raiz.addView(TextView(this).apply { text = "Fondea proyectos con CoDi. Cada aportación va directo a la cuenta del founder: Codi no guarda dinero." })
        val correo = campo("Correo", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS)
        val clave = campo("Contraseña", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD)
        boton("Entrar") {
            val cuerpo = JSONObject().put("correo", correo.text.toString().trim()).put("clave", clave.text.toString())
                .put("canal", "app").put("aparato", Paracaidas.aparato(this))
            enFondo({ api.llamar("login.php", cuerpo) }) { r -> api.token = r.optString("token"); pantallaCobrar() }
        }
        raiz.addView(TextView(this).apply { text = "¿No tienes cuenta? Créala en codi.fulldi.com" ; setPadding(0, 24, 0, 0) })
    }

    private fun pantallaCobrar() {
        limpiar("Recibir aportación")
        val monto = campo("Monto (ej. 85.50)", InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL)
        val concepto = campo("Concepto")
        val tipos = RadioGroup(this)
        val qr = RadioButton(this).apply { text = "QR para que aporten"; id = View.generateViewId(); isChecked = true }
        val push = RadioButton(this).apply { text = "Al celular de quien aporta"; id = View.generateViewId() }
        tipos.addView(qr); tipos.addView(push); raiz.addView(tipos)
        val telefono = campo("Celular (10 dígitos)", InputType.TYPE_CLASS_PHONE).apply { visibility = View.GONE }
        tipos.setOnCheckedChangeListener { _, id -> telefono.visibility = if (id == push.id) View.VISIBLE else View.GONE }
        // Un uid por intento: si se aprieta dos veces o la red reintenta, el servidor devuelve el mismo cobro.
        val uid = UUID.randomUUID().toString()
        boton("Generar QR o solicitud") {
            val centavos = aCentavos(monto.text.toString())
            if (centavos == null || centavos <= 0) { Toast.makeText(this, "Escribe un monto válido", Toast.LENGTH_SHORT).show(); return@boton }
            val cuerpo = JSONObject().put("uid", uid).put("tipo", if (push.isChecked) "push" else "qr")
                .put("monto_centavos", centavos).put("concepto", concepto.text.toString().trim()).put("telefono", telefono.text.toString())
            enFondo({ api.llamar("cobro_crear.php", cuerpo) }) { r -> pantallaCobro(r.getJSONObject("cobro")) }
        }
        boton("Ver aportaciones") { pantallaLista() }
        boton("Salir") {
            enFondo({ runCatching { api.llamar("salir.php", JSONObject()) }; JSONObject() }) { api.token = null; pantallaEntrar() }
        }
    }

    private fun pantallaCobro(c: JSONObject) {
        limpiar(pesos.format(c.optLong("monto_centavos") / 100.0))
        raiz.addView(TextView(this).apply { text = c.optString("concepto") })
        val img = c.optString("qr_imagen", "")
        if (c.optString("tipo") == "qr" && img.isNotEmpty()) {
            val datos = Base64.decode(img.substringAfter("base64,"), Base64.DEFAULT)
            BitmapFactory.decodeByteArray(datos, 0, datos.size)?.let { bmp ->
                raiz.addView(ImageView(this).apply { setImageBitmap(bmp); adjustViewBounds = true; setBackgroundColor(0xFFFFFFFF.toInt()); setPadding(16, 16, 16, 16) })
            }
        } else if (c.optString("tipo") == "qr") {
            raiz.addView(TextView(this).apply { text = "QR simulado (modo de prueba, sin dinero real)" })
        } else {
            raiz.addView(TextView(this).apply { text = "Enviado al celular ••" + c.optString("telefono_ult4") })
        }
        val estado = TextView(this).apply { textSize = 18f; setPadding(0, 24, 0, 24) }
        raiz.addView(estado)
        fun pintar(e: String) { estado.text = mapOf("pendiente" to "Esperando la aportación", "pagado" to "Aportado", "vencido" to "Venció", "fallido" to "No se pudo generar")[e] ?: e }
        pintar(c.optString("estado"))
        boton("Nuevo cobro") { pantallaCobrar() }
        if (c.optString("estado") == "pendiente") {
            val uid = c.optString("uid")
            sondeo = object : Runnable {
                override fun run() {
                    enFondo({ api.llamar("cobros.php?uid=$uid") }) { r ->
                        val e = r.optJSONArray("cobros")?.optJSONObject(0)?.optString("estado") ?: return@enFondo
                        pintar(e)
                        if (e == "pendiente") principal.postDelayed(this, 3000)
                    }
                }
            }.also { principal.postDelayed(it, 3000) }
        }
    }

    private fun pantallaLista() {
        limpiar("Aportaciones")
        val base = BaseLocal(this)
        boton("Recibir aportación") { pantallaCobrar() }
        val caja = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }.also { raiz.addView(it) }
        fun pintar(r: JSONObject) {
            caja.removeAllViews()
            caja.addView(TextView(this).apply { text = "Recibido: " + pesos.format(r.optLong("cobrado_centavos") / 100.0); textSize = 18f })
            val lista = r.optJSONArray("cobros") ?: return
            for (i in 0 until lista.length()) {
                val c = lista.getJSONObject(i)
                caja.addView(TextView(this).apply {
                    text = "${c.optString("concepto")} · ${pesos.format(c.optLong("monto_centavos") / 100.0)} · ${c.optString("estado")}"
                    setPadding(0, 12, 0, 12)
                })
            }
        }
        enFondo({
            val r = api.llamar("cobros.php")
            base.writableDatabase.execSQL("INSERT OR REPLACE INTO sync_estado(clave, valor) VALUES('cobros', ?)", arrayOf(r.toString()))
            r
        }) { pintar(it) }
        // Sin red: lo último que se vio.
        base.readableDatabase.rawQuery("SELECT valor FROM sync_estado WHERE clave = 'cobros'", null).use { cur ->
            if (cur.moveToFirst()) seguro { pintar(JSONObject(cur.getString(0))) }
        }
    }

    /** "85.50" → 8550. Nunca Double para dinero. */
    private fun aCentavos(texto: String): Long? {
        val t = texto.replace(",", "").replace("$", "").trim()
        if (!Regex("""^\d+(\.\d{1,2})?$""").matches(t)) return null
        val partes = t.split(".")
        return partes[0].toLong() * 100 + (partes.getOrNull(1)?.padEnd(2, '0')?.toLong() ?: 0)
    }
}
