package com.cadpel.codi

import android.app.Activity
import android.content.Intent
import android.net.Uri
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
import android.widget.ProgressBar
import android.widget.LinearLayout
import android.widget.RadioButton
import android.widget.RadioGroup
import android.widget.ScrollView
import android.widget.TextView
import android.widget.Toast
import org.json.JSONArray
import org.json.JSONObject
import java.net.URLEncoder
import java.text.NumberFormat
import java.util.Locale
import java.util.UUID
import java.util.concurrent.Executors

/**
 * Codi en el teléfono: directorio público de fundaciones y donar con CoDi (sin cuenta), y para la
 * fundación su estado, sus donativos y cobrar en persona. CoDi necesita red por naturaleza; el
 * directorio y la lista de donativos se guardan para verse sin red.
 * Las pantallas se arman en código para no depender de librerías; se cambian por vistas propias
 * cuando el diseño esté decidido (FALTANTES).
 */
class MainActivity : Activity() {

    private lateinit var api: Api
    private val hilo = Executors.newSingleThreadExecutor()
    private val principal = Handler(Looper.getMainLooper())
    private lateinit var raiz: LinearLayout
    private var sondeo: Runnable? = null
    private var atras: (() -> Unit)? = null
    private val pesos = NumberFormat.getCurrencyInstance(Locale("es", "MX"))

    override fun onCreate(estado: Bundle?) {
        super.onCreate(estado)
        api = Api(this)
        raiz = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL; setPadding(48, 64, 48, 48) }
        setContentView(ScrollView(this).apply { addView(raiz) })
        pantallaDirectorio()
    }

    @Deprecated("Atrás del sistema")
    override fun onBackPressed() {
        val a = atras
        if (a != null) a() else super.onBackPressed()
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

    private fun limpiar(titulo: String, volver: (() -> Unit)? = { pantallaDirectorio() }) {
        sondeo?.let { principal.removeCallbacks(it) }
        sondeo = null
        atras = volver
        raiz.removeAllViews()
        raiz.addView(TextView(this).apply { text = titulo; textSize = 24f; setPadding(0, 0, 0, 24) })
    }

    private fun texto(t: String, tam: Float = 16f, caja: LinearLayout = raiz) =
        TextView(this).apply { text = t; textSize = tam; setPadding(0, 8, 0, 8) }.also { caja.addView(it) }

    private fun campo(pista: String, tipo: Int = InputType.TYPE_CLASS_TEXT) =
        EditText(this).apply { hint = pista; inputType = tipo }.also { raiz.addView(it) }

    private fun boton(texto: String, caja: LinearLayout = raiz, accion: () -> Unit) =
        Button(this).apply { text = texto; setOnClickListener { accion() } }.also { caja.addView(it) }

    private fun guardar(clave: String, r: JSONObject) {
        seguro { BaseLocal(this).writableDatabase.execSQL("INSERT OR REPLACE INTO sync_estado(clave, valor) VALUES(?, ?)", arrayOf(clave, r.toString())) }
    }

    private fun guardado(clave: String): JSONObject? =
        BaseLocal(this).readableDatabase.rawQuery("SELECT valor FROM sync_estado WHERE clave = ?", arrayOf(clave)).use { cur ->
            if (cur.moveToFirst()) runCatching { JSONObject(cur.getString(0)) }.getOrNull() else null
        }

    // ---------- Público: directorio y donar ----------

    private fun pantallaDirectorio(busqueda: String = "") {
        limpiar("Dona directo a fundaciones", null)
        texto("Pagas con CoDi desde la app de tu banco y el donativo llega íntegro a la cuenta de la fundación. Codi no toca tu dinero.")
        val campanas = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }.also { raiz.addView(it) }
        if (busqueda.isEmpty()) enFondo({ api.llamar("campanas.php") }) { r ->
            val lista = r.optJSONArray("campanas") ?: return@enFondo
            for (i in 0 until lista.length()) {
                val c = lista.getJSONObject(i)
                if (c.optString("estado") != "activa") continue
                texto(c.optString("tipo_nombre") + (if (c.optString("zona").isNotEmpty()) " · " + c.optString("zona") else ""), 13f, campanas).setPadding(0, 16, 0, 0)
                boton(c.optString("titulo"), campanas) { pantallaCampana(c.optString("slug")) }
            }
        }
        val q = campo("Busca por nombre o ciudad").apply { setText(busqueda) }
        boton("Buscar") { pantallaDirectorio(q.text.toString().trim()) }
        val caja = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }.also { raiz.addView(it) }
        boton(if (api.token == null) "Soy fundación" else "Mi fundación") { if (api.token == null) pantallaEntrar() else pantallaPanel() }
        fun pintar(r: JSONObject) {
            caja.removeAllViews()
            if (r.optString("pey_modo") == "simulado") texto("Modo de prueba: sin dinero real", 13f, caja)
            val lista = r.optJSONArray("fundaciones") ?: return
            if (lista.length() == 0) texto("Todavía no hay fundaciones publicadas con esa búsqueda.", 16f, caja)
            for (i in 0 until lista.length()) {
                val f = lista.getJSONObject(i)
                texto(f.optString("causa_nombre") + (if (f.optString("ciudad").isNotEmpty()) " · " + f.optString("ciudad") else ""), 13f, caja).setPadding(0, 24, 0, 0)
                texto(f.optString("nombre"), 19f, caja)
                texto(f.optString("descripcion"), 15f, caja)
                boton(if (f.optBoolean("puede_donar")) "Donar a " + f.optString("nombre") else "Ver (sin recibir donativos por ahora)", caja) { pantallaFundacion(f.optString("slug")) }
            }
        }
        val ruta = "directorio.php" + if (busqueda.isEmpty()) "" else "?q=" + URLEncoder.encode(busqueda, "UTF-8")
        if (busqueda.isEmpty()) guardado("directorio")?.let { pintar(it) }
        enFondo({ api.llamar(ruta) }) { r -> if (busqueda.isEmpty()) guardar("directorio", r); pintar(r) }
    }

    /** Campaña especial (emergencia o evento): proyectos de fundaciones verificadas y fondos oficiales. */
    private fun pantallaCampana(slug: String) {
        limpiar("Campaña", { pantallaDirectorio() })
        enFondo({ api.llamar("campanas.php?slug=" + URLEncoder.encode(slug, "UTF-8")) }) { r ->
            val c = r.getJSONObject("campana")
            limpiar(c.optString("titulo"), { pantallaDirectorio() })
            texto(c.optString("tipo_nombre") + (if (c.optString("zona").isNotEmpty()) " · " + c.optString("zona") else "") + (if (c.optString("estado") != "activa") " · terminó" else ""), 13f)
            texto(pesos.format(c.optLong("recibido_centavos") / 100.0) + " en " + c.optInt("donativos") + " donativo(s) a " + c.optInt("fundaciones") + " fundación(es)" +
                (if (c.optBoolean("sin_comision")) " · Codi no cobra comisión en esta campaña" else ""), 14f)
            texto(c.optString("descripcion"))
            texto("Codi no junta el dinero de la campaña: cada donativo va directo a la cuenta de la fundación que eliges.", 13f)
            val enlaces = c.optJSONArray("enlaces")
            if (enlaces != null && enlaces.length() > 0) {
                texto("Fondos oficiales", 19f).setPadding(0, 32, 0, 8)
                texto("Se dona en su página oficial; Codi no cobra ni recibe esos donativos.", 13f)
                for (i in 0 until enlaces.length()) {
                    val e = enlaces.getJSONObject(i)
                    val url = e.optString("url")
                    if (url.startsWith("https://")) boton(e.optString("nombre") + " (" + (Uri.parse(url).host ?: "") + ")") { runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(url))) } }
                }
            }
            texto("Fundaciones verificadas", 19f).setPadding(0, 32, 0, 8)
            val proyectos = c.optJSONArray("proyectos")
            if (proyectos == null || proyectos.length() == 0) texto("Todavía ninguna fundación se ha sumado.", 14f)
            for (i in 0 until (proyectos?.length() ?: 0)) {
                val pr = proyectos!!.getJSONObject(i)
                val f = pr.getJSONObject("fundacion")
                texto(f.optString("nombre") + (if (f.optBoolean("donataria_sat")) " · deducible" else ""), 13f).setPadding(0, 16, 0, 0)
                texto(pr.optString("titulo"), 17f)
                texto(avance(pr), 14f)
                boton(if (pr.optBoolean("puede_donar")) "Ver y donar" else "Ver rendición de cuentas") { pantallaProyecto(f.optString("slug"), pr.optString("slug")) }
            }
        }
    }

    private fun pantallaFundacion(slug: String) {
        limpiar("Fundación")
        enFondo({ api.llamar("directorio.php?slug=" + URLEncoder.encode(slug, "UTF-8")) }) { r ->
            val f = r.getJSONObject("fundacion")
            limpiar(f.optString("nombre"))
            texto(f.optString("causa_nombre") + " · " + f.optString("ciudad"), 13f)
            texto(f.optString("razon_social") + " · RFC " + f.optString("rfc"), 13f)
            if (f.optBoolean("donataria_sat")) texto("Donataria autorizada por el SAT: puede darte recibo deducible", 14f)
            texto(f.optString("descripcion"))
            if (f.optLong("recibido_centavos") > 0) texto("Ha recibido " + pesos.format(f.optLong("recibido_centavos") / 100.0) + " por Codi.", 14f)
            if (f.optBoolean("puede_donar")) formularioDonar(slug, "") else texto("Esta fundación no está recibiendo donativos por ahora.")
            val proyectos = r.optJSONArray("proyectos")
            if (proyectos != null && proyectos.length() > 0) {
                texto("Proyectos", 19f).setPadding(0, 32, 0, 8)
                for (i in 0 until proyectos.length()) {
                    val pr = proyectos.getJSONObject(i)
                    texto(pr.optString("titulo"), 17f)
                    texto(avance(pr), 14f)
                    boton(if (pr.optBoolean("puede_donar")) "Ver y donar" else "Ver rendición de cuentas") { pantallaProyecto(slug, pr.optString("slug")) }
                }
            }
            r.optJSONObject("rendicion")?.let { rendicion(it.optJSONArray("evidencias"), it.optJSONArray("declaraciones")) }
        }
    }

    private fun pantallaProyecto(slug: String, proyecto: String) {
        limpiar("Proyecto", { pantallaFundacion(slug) })
        enFondo({ api.llamar("directorio.php?slug=" + URLEncoder.encode(slug, "UTF-8") + "&proyecto=" + URLEncoder.encode(proyecto, "UTF-8")) }) { r ->
            val pr = r.getJSONObject("proyecto")
            limpiar(pr.optString("titulo"), { pantallaFundacion(slug) })
            texto("Proyecto de " + r.getJSONObject("fundacion").optString("nombre"), 13f)
            pr.optJSONObject("campana")?.let { c -> boton((if (c.optString("tipo") == "emergencia") "Emergencia: " else "Campaña: ") + c.optString("titulo")) { pantallaCampana(c.optString("slug")) } }
            raiz.addView(ProgressBar(this, null, android.R.attr.progressBarStyleHorizontal).apply { max = 100; progress = pr.optInt("avance") })
            texto(avance(pr), 14f)
            texto(pr.optString("descripcion"))
            if (pr.optBoolean("puede_donar")) formularioDonar(slug, proyecto) else texto("Este proyecto ya no está recibiendo donativos.")
            rendicion(pr.optJSONArray("evidencias"), pr.optJSONArray("declaraciones"))
        }
    }

    private fun avance(pr: JSONObject): String =
        pesos.format(pr.optLong("recibido_centavos") / 100.0) + " de " + pesos.format(pr.optLong("meta_centavos") / 100.0) + " (" + pr.optInt("avance") + "%)" +
            (if (pr.optLong("gasto_comprobado_centavos") > 0) " · comprobado " + pesos.format(pr.optLong("gasto_comprobado_centavos") / 100.0) else "") +
            (if (pr.optString("estado") != "activo") " · cerrado" else "") +
            (if (pr.optBoolean("rendicion_pendiente")) " · rendición de cuentas pendiente" else "")

    /** Evidencias y declaraciones públicas. Los archivos y videos se abren en el navegador. */
    private fun rendicion(evidencias: JSONArray?, declaraciones: JSONArray?) {
        texto("Rendición de cuentas", 19f).setPadding(0, 32, 0, 8)
        if (evidencias == null || evidencias.length() == 0) texto("Todavía no hay evidencias.", 14f)
        for (i in 0 until (evidencias?.length() ?: 0)) {
            val e = evidencias!!.getJSONObject(i)
            val gasto = if (e.isNull("gasto_centavos")) "" else " · ampara " + pesos.format(e.optLong("gasto_centavos") / 100.0)
            texto(e.optString("tipo_nombre") + ": " + e.optString("titulo") + gasto, 15f)
            if (e.optString("estado") == "retirada") { texto("Retirada: " + e.optString("motivo"), 13f); continue }
            val destino = e.optString("url").takeIf { it.startsWith("https://") } ?: e.optString("archivo").takeIf { it.startsWith("/api/") }?.let { API_URL.removeSuffix("/api/") + it }
            if (destino != null) boton("Abrir") { runCatching { startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(destino))) } }
        }
        for (i in 0 until (declaraciones?.length() ?: 0)) {
            val d = declaraciones!!.getJSONObject(i)
            texto(d.optString("nombre") + ", " + d.optString("cargo") + ", declaró bajo protesta de decir verdad el " + d.optString("creado_en").take(10) +
                " que los donativos se usaron para lo anunciado. Recibido: " + pesos.format(d.optLong("recibido_centavos") / 100.0) +
                " · ejercido: " + pesos.format(d.optLong("ejercido_centavos") / 100.0) + ".", 14f)
        }
    }

    private fun formularioDonar(slug: String, proyecto: String) {
        texto(if (proyecto.isEmpty()) "Donar con CoDi" else "Donar a este proyecto con CoDi", 19f).setPadding(0, 32, 0, 8)
        val monto = campo("Monto en pesos (ej. 200)", InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL).apply { setText("200") }
        val tipos = RadioGroup(this)
        val qr = RadioButton(this).apply { text = "Código QR (otro teléfono o la pantalla)"; id = View.generateViewId() }
        val push = RadioButton(this).apply { text = "Solicitud a mi celular (llega a la app de mi banco)"; id = View.generateViewId(); isChecked = true }
        tipos.addView(push); tipos.addView(qr); raiz.addView(tipos)
        val telefono = campo("Tu celular registrado en tu banco (10 dígitos)", InputType.TYPE_CLASS_PHONE)
        tipos.setOnCheckedChangeListener { _, id -> telefono.visibility = if (id == push.id) View.VISIBLE else View.GONE }
        // Un uid por intento: si se aprieta dos veces o la red reintenta, el servidor devuelve el mismo donativo.
        val uid = UUID.randomUUID().toString()
        boton("Donar") {
            val centavos = aCentavos(monto.text.toString())
            if (centavos == null || centavos < 100) { Toast.makeText(this, "Escribe un monto válido (mínimo $1)", Toast.LENGTH_SHORT).show(); return@boton }
            if (push.isChecked && !Regex("""^\d{10}$""").matches(telefono.text.toString())) { Toast.makeText(this, "Escribe tu celular a 10 dígitos", Toast.LENGTH_SHORT).show(); return@boton }
            val cuerpo = JSONObject().put("slug", slug).put("proyecto", proyecto).put("uid", uid).put("tipo", if (push.isChecked) "push" else "qr")
                .put("monto_centavos", centavos).put("telefono", telefono.text.toString())
            enFondo({ api.llamar("donar.php", cuerpo) }) { d -> pantallaDonativo(slug, d.getJSONObject("donativo")) }
        }
    }

    private fun pantallaDonativo(slug: String, c: JSONObject) {
        limpiar("Donativo de " + pesos.format(c.optLong("monto_centavos") / 100.0), { pantallaFundacion(slug) })
        mostrarQR(c)
        val estado = texto("", 18f)
        fun pintar(e: String) { estado.text = if (e == "pagado") "¡Gracias! Tu donativo llegó a la fundación." else NOMBRES[e] ?: e }
        pintar(c.optString("estado"))
        boton("Volver al directorio") { pantallaDirectorio() }
        if (c.optString("estado") == "pendiente") sondear("donar.php?slug=" + URLEncoder.encode(slug, "UTF-8") + "&uid=" + c.optString("uid"), { it.optJSONObject("donativo")?.optString("estado") }) { pintar(it) }
    }

    // ---------- Fundación ----------

    private fun pantallaEntrar() {
        limpiar("Soy fundación")
        texto("Entra con la cuenta de tu fundación. Para registrarla: codi.fulldi.com/entrar (inscripción \$1,500 única y 1% de lo que recibas al mes; si no recibes, no pagas).")
        val correo = campo("Correo", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_EMAIL_ADDRESS)
        val clave = campo("Contraseña", InputType.TYPE_CLASS_TEXT or InputType.TYPE_TEXT_VARIATION_PASSWORD)
        boton("Entrar") {
            val cuerpo = JSONObject().put("correo", correo.text.toString().trim()).put("clave", clave.text.toString())
                .put("canal", "app").put("aparato", Paracaidas.aparato(this))
            enFondo({ api.llamar("login.php", cuerpo) }) { r -> api.token = r.optString("token"); pantallaPanel() }
        }
    }

    private fun pantallaPanel() {
        limpiar("Mi fundación")
        val caja = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }.also { raiz.addView(it) }
        boton("Donativos recibidos") { pantallaLista() }
        boton("Cobrar en persona (QR)") { pantallaCobrar() }
        boton("Directorio") { pantallaDirectorio() }
        boton("Salir") {
            enFondo({ runCatching { api.llamar("salir.php", JSONObject()) }; JSONObject() }) { api.token = null; pantallaDirectorio() }
        }
        enFondo({ api.llamar("fundacion.php") }) { r ->
            val f = r.optJSONObject("fundacion")
            if (f == null) { texto("Completa los datos de tu fundación en codi.fulldi.com/panel.", 16f, caja); return@enFondo }
            texto(f.optString("nombre"), 19f, caja)
            texto(f.optString("estado_nombre"), 16f, caja)
            if (f.optString("motivo").isNotEmpty()) texto(f.optString("motivo"), 15f, caja)
            val debe = r.optJSONArray("cuotas")?.let { l -> (0 until l.length()).map { l.getJSONObject(it) }.filter { it.optString("estado") in listOf("pendiente", "vencida") } } ?: emptyList()
            for (c in debe) texto("Por pagar a Codi: " + pesos.format(c.optLong("monto_centavos") / 100.0) + " (" + (if (c.optString("tipo") == "inscripcion") "inscripción" else "comisión " + c.optString("periodo")) + "). Págalo en codi.fulldi.com/panel.", 15f, caja)
        }
    }

    private fun pantallaCobrar() {
        limpiar("Cobrar en persona", { pantallaPanel() })
        texto("Para eventos o colectas: generas el QR y la persona lo escanea con la app de su banco.")
        val monto = campo("Monto (vacío: quien dona lo escribe)", InputType.TYPE_CLASS_NUMBER or InputType.TYPE_NUMBER_FLAG_DECIMAL)
        val concepto = campo("Concepto").apply { setText("Donativo") }
        val tipos = RadioGroup(this)
        val qr = RadioButton(this).apply { text = "QR en pantalla"; id = View.generateViewId(); isChecked = true }
        val push = RadioButton(this).apply { text = "Al celular de quien dona"; id = View.generateViewId() }
        tipos.addView(qr); tipos.addView(push); raiz.addView(tipos)
        val telefono = campo("Celular (10 dígitos)", InputType.TYPE_CLASS_PHONE).apply { visibility = View.GONE }
        tipos.setOnCheckedChangeListener { _, id -> telefono.visibility = if (id == push.id) View.VISIBLE else View.GONE }
        // Un uid por intento: si se aprieta dos veces o la red reintenta, el servidor devuelve el mismo cobro.
        val uid = UUID.randomUUID().toString()
        boton("Generar") {
            val centavos = if (monto.text.isBlank()) 0L else aCentavos(monto.text.toString())
            if (centavos == null) { Toast.makeText(this, "Escribe un monto válido", Toast.LENGTH_SHORT).show(); return@boton }
            val cuerpo = JSONObject().put("uid", uid).put("tipo", if (push.isChecked) "push" else "qr")
                .put("monto_centavos", centavos).put("concepto", concepto.text.toString().trim()).put("telefono", telefono.text.toString())
            enFondo({ api.llamar("cobro_crear.php", cuerpo) }) { r -> pantallaCobro(r.getJSONObject("cobro")) }
        }
    }

    /** QR de Banxico (imagen) o, en modo de prueba, el aviso de que es simulado. */
    private fun mostrarQR(c: JSONObject) {
        val img = c.optString("qr_imagen", "").let { if (it == "null") "" else it }
        if (c.optString("tipo") == "qr" && img.isNotEmpty()) {
            val datos = Base64.decode(img.substringAfter("base64,"), Base64.DEFAULT)
            BitmapFactory.decodeByteArray(datos, 0, datos.size)?.let { bmp ->
                raiz.addView(ImageView(this).apply { setImageBitmap(bmp); adjustViewBounds = true; setBackgroundColor(0xFFFFFFFF.toInt()); setPadding(16, 16, 16, 16) })
            }
        } else if (c.optString("tipo") == "qr") {
            texto("QR simulado (modo de prueba, sin dinero real)")
        } else {
            texto("Llegó una solicitud de cobro CoDi al celular ••" + c.optString("telefono_ult4") + ". Ábrela en la app del banco y autoriza.")
        }
    }

    /** Pregunta cada 3 s hasta que deje de estar pendiente. */
    private fun sondear(ruta: String, leer: (JSONObject) -> String?, pintar: (String) -> Unit) {
        sondeo = object : Runnable {
            override fun run() {
                enFondo({ api.llamar(ruta) }) { r ->
                    val e = leer(r) ?: return@enFondo
                    pintar(e)
                    if (e == "pendiente" && sondeo === this) principal.postDelayed(this, 3000)
                }
            }
        }.also { principal.postDelayed(it, 3000) }
    }

    private fun pantallaCobro(c: JSONObject) {
        limpiar(if (c.optLong("monto_centavos") > 0) pesos.format(c.optLong("monto_centavos") / 100.0) else "Monto libre", { pantallaCobrar() })
        texto(c.optString("concepto"))
        mostrarQR(c)
        val estado = texto("", 18f)
        fun pintar(e: String) { estado.text = NOMBRES[e] ?: e }
        pintar(c.optString("estado"))
        boton("Otro") { pantallaCobrar() }
        if (c.optString("estado") == "pendiente") sondear("cobros.php?uid=" + c.optString("uid"), { it.optJSONArray("cobros")?.optJSONObject(0)?.optString("estado") }) { pintar(it) }
    }

    private fun pantallaLista() {
        limpiar("Donativos", { pantallaPanel() })
        val caja = LinearLayout(this).apply { orientation = LinearLayout.VERTICAL }.also { raiz.addView(it) }
        fun pintar(r: JSONObject) {
            caja.removeAllViews()
            texto("Recibido: " + pesos.format(r.optLong("cobrado_centavos") / 100.0), 18f, caja)
            val lista = r.optJSONArray("cobros") ?: return
            for (i in 0 until lista.length()) {
                val c = lista.getJSONObject(i)
                val m = if (c.optLong("pagado_centavos") > 0) c.optLong("pagado_centavos") else c.optLong("monto_centavos")
                texto("${c.optString("creado_en").take(10)} · ${if (m > 0) pesos.format(m / 100.0) else "Libre"} · ${NOMBRES[c.optString("estado")] ?: c.optString("estado")}", 15f, caja)
            }
        }
        // Sin red: lo último que se vio.
        guardado("cobros")?.let { pintar(it) }
        enFondo({ api.llamar("cobros.php") }) { r -> guardar("cobros", r); pintar(r) }
    }

    /** "85.50" → 8550. Nunca Double para dinero. */
    private fun aCentavos(texto: String): Long? {
        val t = texto.replace(",", "").replace("$", "").trim()
        if (!Regex("""^\d+(\.\d{1,2})?$""").matches(t)) return null
        val partes = t.split(".")
        return partes[0].toLong() * 100 + (partes.getOrNull(1)?.padEnd(2, '0')?.toLong() ?: 0)
    }

    companion object {
        val NOMBRES = mapOf("creando" to "Generando…", "pendiente" to "Esperando el pago", "pagado" to "Recibido", "vencido" to "Venció", "fallido" to "No se pudo generar", "cancelado" to "Cancelado")
    }
}
