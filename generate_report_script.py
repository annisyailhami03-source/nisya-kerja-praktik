
import sqlite3
import os
from datetime import datetime, date

BASE_DIR = os.path.abspath(os.path.dirname(__file__))
DB_PATH = os.path.join(BASE_DIR, "instance", "simontaq.db")

def create_latest_report():
    if not os.path.exists(DB_PATH):
        print("Database file not found!")
        return

    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    db = conn.cursor()

    try:
        # Get an active admin user ID to act as creator
        user = db.execute("SELECT id FROM users WHERE role = 'admin' AND status = 'active' LIMIT 1").fetchone()
        if not user:
            print("No active admin user found to create report.")
            return
        user_id = user['id']

        # Use today's date for period
        today_iso = date.today().isoformat()
        periode_mulai = today_iso
        periode_selesai = today_iso
        keterangan = "Laporan harian otomatis dibuat oleh sistem."

        # 1. Total Tahanan Saat Ini
        jumlah_tahanan_saat_ini = db.execute("SELECT COUNT(*) AS c FROM tahanan WHERE status = 'ditahan'").fetchone()["c"]
        
        # 2. Data Tahanan Masuk
        tahanan_masuk_rows = db.execute(
            "SELECT nama_tahanan, umur, jenis_kelamin, pasal FROM tahanan WHERE tanggal_masuk BETWEEN ? AND ?",
            (periode_mulai, periode_selesai),
        ).fetchall()
        
        list_masuk = []
        for r in tahanan_masuk_rows:
            detail = f"{r['nama_tahanan']} ({r['jenis_kelamin']}, {r['umur']} thn, {r['pasal']})"
            list_masuk.append(detail)
        
        data_tahanan_masuk = "; ".join(list_masuk) if list_masuk else "-"
        total_tahanan_masuk_count = len(list_masuk)

        # 3. Data Tahanan Keluar
        tahanan_keluar_rows = db.execute(
            "SELECT nama_tahanan, umur, jenis_kelamin, pasal FROM tahanan WHERE tanggal_keluar BETWEEN ? AND ?",
            (periode_mulai, periode_selesai),
        ).fetchall()
        
        list_keluar = []
        for r in tahanan_keluar_rows:
            detail = f"{r['nama_tahanan']} ({r['jenis_kelamin']}, {r['umur']} thn, {r['pasal']})"
            list_keluar.append(detail)
            
        data_tahanan_keluar = "; ".join(list_keluar) if list_keluar else "-"
        total_tahanan_keluar_count = len(list_keluar)

        total_sel = db.execute("SELECT COUNT(*) AS c FROM sel").fetchone()["c"]

        # Insert report
        db.execute(
            """
            INSERT INTO laporan (jenis_laporan, periode_mulai, periode_selesai, total_tahanan, total_tahanan_keluar, total_sel, user_id, file_laporan, created_at, data_tahanan_masuk, data_tahanan_keluar, jumlah_tahanan_saat_ini, keterangan)
            VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)
            """,
            (
                "harian",
                periode_mulai,
                periode_selesai,
                total_tahanan_masuk_count,
                total_tahanan_keluar_count,
                total_sel,
                user_id,
                datetime.utcnow().isoformat(timespec="seconds"),
                data_tahanan_masuk,
                data_tahanan_keluar,
                jumlah_tahanan_saat_ini,
                keterangan
            ),
        )
        
        # Log activity
        db.execute(
            "INSERT INTO activity_log (user_id, activity, description, created_at) VALUES (?, ?, ?, ?)",
            (user_id, "Generate Laporan", f"Generate laporan periode {periode_mulai} - {periode_selesai} (via script)", datetime.utcnow().isoformat(timespec="seconds")),
        )

        conn.commit()
        print(f"Laporan berhasil dibuat untuk periode {today_iso}!")
        print(f"Total Tahanan Masuk: {total_tahanan_masuk_count}")
        print(f"Total Tahanan Keluar: {total_tahanan_keluar_count}")
        print(f"Jumlah Tahanan Saat Ini: {jumlah_tahanan_saat_ini}")

    except Exception as e:
        print(f"Error creating report: {e}")
    finally:
        conn.close()

if __name__ == "__main__":
    create_latest_report()
