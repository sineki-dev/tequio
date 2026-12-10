package com.cadpel.codi

import android.content.ContentValues
import android.content.Context
import android.database.sqlite.SQLiteDatabase
import android.database.sqlite.SQLiteOpenHelper
import java.util.UUID

/**
 * Base local (MOTOR.md §2.2 y §3). Plantilla del motor de apps de Sineki.
 *
 * Reglas:
 * - VERSION sube con cada cambio de esquema; onUpgrade corre crearTablas(), que es idempotente.
 *   Nunca se borra ni se recrea una tabla con datos. Columnas nuevas con agregarColumna().
 * - Toda tabla que viaja lleva `uid` (único), `actualizado_en` y triggers que anotan en
 *   `sync_pendientes` salvo que `sync_silencio` tenga una fila.
 * - Dinero en centavos (INTEGER). Nunca REAL para dinero.
 */
class BaseLocal(ctx: Context) : SQLiteOpenHelper(ctx, "app.db", null, VERSION) {

    companion object {
        /** v1 base. Anota aquí cada subida: v2 …, v3 … */
        const val VERSION = 1

        /**
         * Tablas que viajan al servidor. Deben ser las mismas de TABLAS_SYNC en servidor/sincronia.php
         * y cada una tiene su migración en el servidor (`clientes`: 003). lanzar.py compara los dos lados.
         */
        val TABLAS_SYNC = listOf("clientes")

        fun nuevoUid(): String = UUID.randomUUID().toString()
    }

    override fun onCreate(db: SQLiteDatabase) = crearTablas(db)

    override fun onUpgrade(db: SQLiteDatabase, antes: Int, ahora: Int) = crearTablas(db)

    /** Idempotente: se puede correr mil veces. */
    fun crearTablas(db: SQLiteDatabase) {
        db.execSQL("CREATE TABLE IF NOT EXISTS sync_pendientes (id INTEGER PRIMARY KEY AUTOINCREMENT, tabla TEXT NOT NULL, uid TEXT NOT NULL, op TEXT NOT NULL, hecho_en TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')))")
        db.execSQL("CREATE TABLE IF NOT EXISTS sync_silencio (x INTEGER)")
        db.execSQL("CREATE TABLE IF NOT EXISTS sync_estado (clave TEXT PRIMARY KEY, valor TEXT)")
        db.execSQL("CREATE TABLE IF NOT EXISTS ops_hechas (uid TEXT PRIMARY KEY, hecho_en TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')))")

        db.execSQL("""CREATE TABLE IF NOT EXISTS clientes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            uid TEXT NOT NULL UNIQUE,
            nombre TEXT NOT NULL,
            telefono TEXT NOT NULL DEFAULT '',
            borrado INTEGER NOT NULL DEFAULT 0,
            actualizado_en TEXT NOT NULL DEFAULT (strftime('%Y-%m-%dT%H:%M:%fZ','now')))""")
        // Ejemplo de columna nueva en una versión futura:
        // agregarColumna(db, "clientes", "notas", "TEXT NOT NULL DEFAULT ''")

        TABLAS_SYNC.forEach { anotador(db, it) }
    }

    /** Agrega una columna sólo si no existe (SQLite no tiene ADD COLUMN IF NOT EXISTS). */
    fun agregarColumna(db: SQLiteDatabase, tabla: String, columna: String, definicion: String) {
        db.rawQuery("PRAGMA table_info($tabla)", null).use { c ->
            while (c.moveToNext()) if (c.getString(1) == columna) return
        }
        db.execSQL("ALTER TABLE $tabla ADD COLUMN $columna $definicion")
    }

    /** Triggers que anotan cada cambio para subirlo, callados mientras sync_silencio tenga una fila. */
    private fun anotador(db: SQLiteDatabase, tabla: String) {
        for ((cuando, op, fila) in listOf(Triple("INSERT", "alta", "NEW"), Triple("UPDATE", "cambio", "NEW"), Triple("DELETE", "baja", "OLD"))) {
            db.execSQL("""CREATE TRIGGER IF NOT EXISTS sync_${tabla}_$op AFTER $cuando ON $tabla
                WHEN (SELECT COUNT(*) FROM sync_silencio) = 0
                BEGIN INSERT INTO sync_pendientes(tabla, uid, op) VALUES ('$tabla', $fila.uid, '$op'); END""")
        }
    }

    /**
     * Aplica una operación UNA vez por uid. La usan pantalla, asistente, sincronía y otros aparatos:
     * nunca lógica duplicada. Las operaciones son sumas o valores absolutos, nunca «reemplaza todo».
     */
    fun aplicarOp(uidOp: String, cuerpo: (SQLiteDatabase) -> Unit): Boolean {
        val db = writableDatabase
        db.beginTransaction()
        try {
            val nueva = db.insertWithOnConflict("ops_hechas", null, ContentValues().apply { put("uid", uidOp) }, SQLiteDatabase.CONFLICT_IGNORE) != -1L
            if (nueva) cuerpo(db)
            db.setTransactionSuccessful()
            return nueva
        } finally {
            db.endTransaction()
        }
    }

    /**
     * Borra todo lo local SIN que el borrado viaje al servidor (salir de la cuenta, 423 «ya no
     * perteneces»). Nunca usar DELETE normal para esto.
     */
    fun borrarTodoCallado() {
        val db = writableDatabase
        db.beginTransaction()
        try {
            db.execSQL("INSERT INTO sync_silencio(x) VALUES(1)")
            TABLAS_SYNC.forEach { db.execSQL("DELETE FROM $it") }
            db.execSQL("DELETE FROM sync_pendientes")
            db.execSQL("DELETE FROM sync_estado")
            db.execSQL("DELETE FROM sync_silencio")
            db.setTransactionSuccessful()
        } finally {
            db.endTransaction()
        }
    }
}
