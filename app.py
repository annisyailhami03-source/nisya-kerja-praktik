from __future__ import annotations

import os
import sqlite3
from datetime import datetime, date
from functools import wraps
from typing import Any, Optional

import qrcode
from flask import (
    Flask,
    abort,
    flash,
    g,
    redirect,
    render_template,
    request,
    session,
    url_for,
)
from werkzeug.security import check_password_hash, generate_password_hash
from werkzeug.utils import secure_filename


BASE_DIR = os.path.abspath(os.path.dirname(__file__))
DB_PATH = os.path.join(BASE_DIR, "instance", "simontaq.db")


def _ensure_qr_dir() -> str:
    qr_dir = os.path.join(BASE_DIR, "static", "qrcodes")
    os.makedirs(qr_dir, exist_ok=True)
    return qr_dir


def _qr_filename_for_sel(sel_id: int) -> str:
    return f"qrcodes/sel_{sel_id}.png"


def _generate_qr_png(data: str, abs_out_path: str) -> None:
    img = qrcode.make(data)
    img.save(abs_out_path)


def ensure_sel_qr(app: Flask, db: sqlite3.Connection, sel_id: int) -> None:
    row = db.execute("SELECT id, nama_sel, kapasitas, lokasi, qr_image FROM sel WHERE id = ?", (sel_id,)).fetchone()
    if row is None:
        return

    # Fetch detainees in this cell
    tahanan_rows = db.execute(
        "SELECT nama_tahanan FROM tahanan WHERE sel_id = ? AND status = 'ditahan'", 
        (sel_id,)
    ).fetchall()
    tahanan_list = [r["nama_tahanan"] for r in tahanan_rows]

    # Construct QR Text
    qr_text = f"SI-MONTAQ - POLSEK IBUN\n"
    qr_text += f"------------------------------\n"
    qr_text += f"DATA RUANG SEL\n"
    qr_text += f"------------------------------\n"
    qr_text += f"NAMA SEL         : {row['nama_sel']}\n"
    qr_text += f"LOKASI           : {row['lokasi']}\n"
    qr_text += f"KAPASITAS HUNIAN : {len(tahanan_list)} / {row['kapasitas']} Orang\n"
    qr_text += f"------------------------------\n"
    qr_text += f"DAFTAR PENGHUNI :\n"
    
    if tahanan_list:
        for i, name in enumerate(tahanan_list, 1):
            qr_text += f"{i}. {name}\n"
    else:
        qr_text += "- SEL KOSONG -\n"
    
    qr_text += f"------------------------------\n"
    qr_text += f"Update: {datetime.now().strftime('%d/%m/%Y %H:%M')}"

    rel_path = row["qr_image"] or _qr_filename_for_sel(sel_id)
    abs_path = os.path.join(BASE_DIR, "static", rel_path.replace("/", os.sep))
    _ensure_qr_dir()

    # Re-generate QR image every time to ensure it shows latest prisoner list
    _generate_qr_png(qr_text, abs_path)

    db.execute("UPDATE sel SET qr_data = ?, qr_image = ? WHERE id = ?", (qr_text, rel_path, sel_id))
    db.commit()


def ensure_user_qr(app: Flask, db: sqlite3.Connection, user_id: int) -> None:
    row = db.execute("SELECT id, username, qr_token, qr_image FROM users WHERE id = ?", (user_id,)).fetchone()
    if row is None:
        return

    # Create token if missing
    import uuid
    if not row["qr_token"]:
        token = f"USER-{row['id']}-{uuid.uuid4().hex[:8].upper()}"
        db.execute("UPDATE users SET qr_token = ? WHERE id = ?", (token, user_id))
        db.commit()
        row = db.execute("SELECT id, username, qr_token, qr_image FROM users WHERE id = ?", (user_id,)).fetchone()

    qr_token = row["qr_token"]
    # Check if image needs generation
    rel_path = row["qr_image"] or f"qrcodes/user_{user_id}.png"
    abs_path = os.path.join(BASE_DIR, "static", rel_path.replace("/", os.sep))
    
    # Ensure dir exists
    os.makedirs(os.path.dirname(abs_path), exist_ok=True)

    if not os.path.exists(abs_path):
        _generate_qr_png(qr_token, abs_path)
        # Update DB with path if it wasn't there
        db.execute("UPDATE users SET qr_image = ? WHERE id = ?", (rel_path, user_id))
        db.commit()
    elif not row["qr_image"]:
        db.execute("UPDATE users SET qr_image = ? WHERE id = ?", (rel_path, user_id))
        db.commit()


def get_sel_occupied(db: sqlite3.Connection, sel_id: int, exclude_tahanan_id: Optional[int] = None) -> int:
    if exclude_tahanan_id is None:
        row = db.execute(
            "SELECT COUNT(*) AS c FROM tahanan WHERE sel_id = ? AND status = 'ditahan'",
            (sel_id,),
        ).fetchone()
    else:
        row = db.execute(
            "SELECT COUNT(*) AS c FROM tahanan WHERE sel_id = ? AND status = 'ditahan' AND id != ?",
            (sel_id, exclude_tahanan_id),
        ).fetchone()
    return int(row["c"])


def sel_has_capacity(db: sqlite3.Connection, sel_id: int, exclude_tahanan_id: Optional[int] = None) -> bool:
    s = db.execute("SELECT kapasitas FROM sel WHERE id = ?", (sel_id,)).fetchone()
    if s is None:
        return False
    occupied = get_sel_occupied(db, sel_id, exclude_tahanan_id=exclude_tahanan_id)
    return occupied < int(s["kapasitas"])


def create_app() -> Flask:
    app = Flask(__name__)
    app.config["SECRET_KEY"] = os.environ.get("SIMONTAQ_SECRET_KEY", "dev-secret-key")
    app.config["DATABASE"] = DB_PATH

    os.makedirs(os.path.join(BASE_DIR, "instance"), exist_ok=True)

    @app.teardown_appcontext
    def close_db(exception: Optional[BaseException]) -> None:
        db = g.pop("db", None)
        if db is not None:
            db.close()

    @app.cli.command("init-db")
    def init_db_command() -> None:
        init_db(app)
        print("Initialized the database.")

    @app.context_processor
    def inject_today():
        return {
            "today": date.today().strftime("%Y-%m-%d"),
            "today_display": date.today().strftime("%d-%m-%Y"),
        }

    register_routes(app)
    return app


def get_db(app: Flask) -> sqlite3.Connection:
    if "db" not in g:
        conn = sqlite3.connect(app.config["DATABASE"])
        conn.row_factory = sqlite3.Row
        conn.execute("PRAGMA foreign_keys = ON")
        ensure_users_profile_photo_column(conn)
        ensure_users_nim_column(conn)
        ensure_users_qr_token_column(conn)
        ensure_tahanan_pasal_column(conn)
        ensure_tahanan_tanggal_penahanan_akhir_column(conn)
        ensure_tahanan_no_lp_column(conn)
        ensure_laporan_columns(conn)
        g.db = conn
    return g.db


def ensure_tahanan_no_lp_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(tahanan)").fetchall()
    col_names = {c["name"] for c in cols}
    if "no_lp" not in col_names:
        db.execute("ALTER TABLE tahanan ADD COLUMN no_lp TEXT")
        db.commit()


def ensure_laporan_columns(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(laporan)").fetchall()
    col_names = {c["name"] for c in cols}
    if "data_tahanan_masuk" not in col_names:
        db.execute("ALTER TABLE laporan ADD COLUMN data_tahanan_masuk TEXT")
    if "data_tahanan_keluar" not in col_names:
        db.execute("ALTER TABLE laporan ADD COLUMN data_tahanan_keluar TEXT")
    if "jumlah_tahanan_saat_ini" not in col_names:
        db.execute("ALTER TABLE laporan ADD COLUMN jumlah_tahanan_saat_ini INTEGER")
    if "keterangan" not in col_names:
        db.execute("ALTER TABLE laporan ADD COLUMN keterangan TEXT")
    if "total_tahanan_keluar" not in col_names:
        db.execute("ALTER TABLE laporan ADD COLUMN total_tahanan_keluar INTEGER DEFAULT 0")
    db.commit()


def ensure_users_profile_photo_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(users)").fetchall()
    col_names = {c["name"] for c in cols}
    if "profile_photo" not in col_names:
        db.execute("ALTER TABLE users ADD COLUMN profile_photo TEXT")
        db.commit()


def ensure_users_nim_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(users)").fetchall()
    col_names = {c["name"] for c in cols}
    if "nim" not in col_names:
        db.execute("ALTER TABLE users ADD COLUMN nim TEXT")
        db.commit()


def ensure_users_qr_token_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(users)").fetchall()
    col_names = {c["name"] for c in cols}
    if "qr_token" not in col_names:
        db.execute("ALTER TABLE users ADD COLUMN qr_token TEXT")
        db.execute("ALTER TABLE users ADD COLUMN qr_image TEXT")
        db.commit()


def ensure_tahanan_pasal_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(tahanan)").fetchall()
    col_names = {c["name"] for c in cols}
    if "pasal" not in col_names:
        db.execute("ALTER TABLE tahanan ADD COLUMN pasal TEXT")
        db.commit()


def ensure_tahanan_tanggal_penahanan_akhir_column(db: sqlite3.Connection) -> None:
    cols = db.execute("PRAGMA table_info(tahanan)").fetchall()
    col_names = {c["name"] for c in cols}
    if "tanggal_penahanan_akhir" not in col_names:
        db.execute("ALTER TABLE tahanan ADD COLUMN tanggal_penahanan_akhir TEXT")
        db.commit()


def init_db(app: Flask) -> None:
    db = sqlite3.connect(app.config["DATABASE"])
    db.row_factory = sqlite3.Row
    db.execute("PRAGMA foreign_keys = ON")

    schema_path = os.path.join(BASE_DIR, "schema.sql")
    with open(schema_path, "r", encoding="utf-8") as f:
        db.executescript(f.read())

    # Seed users based on sketch
    user_seeds = [
        ("superadmin", "superadmin123", "Iptu Deny Fourtjahjanto SH", "72010314", "admin"),
        ("administrasi1", "administrasi123", "Aiptu Yohan Aprianto", "74080569", "petugas_jaga"),
        ("administrasi2", "administrasi123", "Aipda Yudiansyah", "83061049", "petugas_jaga"),
        ("administrasi3", "administrasi123", "Bripka Dana Supriatna", "78040568", "petugas_jaga"),
        ("admin", "admin123", "Annisya Ilhami Khoirunnisya", None, "administrasi"),
    ]
    
    for username, password, nama, nim, role in user_seeds:
        existing = db.execute("SELECT id FROM users WHERE username = ?", (username,)).fetchone()
        if existing is None:
            db.execute(
                "INSERT INTO users (username, password_hash, nama, nim, role, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', ?)",
                (
                    username,
                    generate_password_hash(password),
                    nama,
                    nim,
                    role,
                    datetime.utcnow().isoformat(timespec="seconds"),
                ),
            )
        else:
            # Update existing to match seed if found (optional but good for consistency)
            db.execute(
                "UPDATE users SET nama = ?, nim = ?, role = ? WHERE username = ?",
                (nama, nim, role, username)
            )

    # Seed sample sel if empty
    sel_count = db.execute("SELECT COUNT(*) AS c FROM sel").fetchone()["c"]
    if sel_count == 0:
        seeds = [
            ("Sel A1", 2, "Lantai 1", "baik"),
            ("Sel A2", 2, "Lantai 1", "baik"),
            ("Sel B1", 3, "Lantai 2", "baik"),
            ("Sel B2", 3, "Lantai 2", "baik"),
            ("Sel C1", 4, "Lantai 3", "baik"),
        ]
        for (n, k, l, c) in seeds:
            db.execute(
                "INSERT INTO sel (nama_sel, kapasitas, lokasi, kondisi, qr_data, qr_image, created_at) VALUES (?, ?, ?, ?, NULL, NULL, ?)",
                (n, k, l, c, datetime.utcnow().isoformat(timespec="seconds")),
            )

    # Ensure QR for all sel (seeded or existing)
    sel_ids = db.execute("SELECT id FROM sel").fetchall()
    for r in sel_ids:
        ensure_sel_qr(app, db, int(r["id"]))

    # Ensure QR for all users
    user_ids = db.execute("SELECT id FROM users").fetchall()
    for r in user_ids:
        ensure_user_qr(app, db, int(r["id"]))

    db.commit()
    db.close()


def login_required(view):
    @wraps(view)
    def wrapped(*args, **kwargs):
        if "user_id" not in session:
            return redirect(url_for("login"))
        return view(*args, **kwargs)

    return wrapped


def role_required(*allowed_roles: str):
    def decorator(view):
        @wraps(view)
        def wrapped(*args, **kwargs):
            if "user_id" not in session:
                return redirect(url_for("login"))
            if session.get("role") not in allowed_roles:
                abort(403)
            return view(*args, **kwargs)

        return wrapped

    return decorator


def log_activity(app: Flask, user_id: int, activity: str, description: str = "") -> None:
    db = get_db(app)
    db.execute(
        "INSERT INTO activity_log (user_id, activity, description, created_at) VALUES (?, ?, ?, ?)",
        (user_id, activity, description, datetime.utcnow().isoformat(timespec="seconds")),
    )
    db.commit()


def register_routes(app: Flask) -> None:
    @app.get("/")
    def root():
        if "user_id" in session:
            return redirect(url_for("dashboard"))
        return redirect(url_for("login"))

    @app.route("/login", methods=["GET", "POST"])
    def login():
        if request.method == "POST":
            db = get_db(app)

            if request.form.get("qr_token"):
                qr_token = (request.form.get("qr_token") or "").strip()
                user = db.execute(
                    "SELECT id, username, password_hash, nama, nim, role, status, profile_photo FROM users WHERE qr_token = ?",
                    (qr_token,),
                ).fetchone()
                if user is None:
                    flash("QR Code tidak valid!", "danger")
                    return render_template("login.html")
            else:
                username = (request.form.get("username") or "").strip()
                password = request.form.get("password") or ""

                user = db.execute(
                    "SELECT id, username, password_hash, nama, nim, role, status, profile_photo FROM users WHERE username = ?",
                    (username,),
                ).fetchone()

                if user is None or user["status"] != "active" or not check_password_hash(user["password_hash"], password):
                    flash("Username atau password salah!", "danger")
                    return render_template("login.html")

            session.clear()
            session["user_id"] = user["id"]
            session["username"] = user["username"]
            session["nama"] = user["nama"]
            session["role"] = user["role"]
            session["profile_photo"] = user["profile_photo"]
            session["nim"] = user["nim"]

            log_activity(app, user["id"], "Login", "User login ke sistem")
            return redirect(url_for("dashboard"))

        return render_template("login.html")

    @app.get("/logout")
    def logout():
        user_id = session.get("user_id")
        if user_id:
            log_activity(app, int(user_id), "Logout", "User logout dari sistem")
        session.clear()
        return redirect(url_for("login"))

    @app.get("/dashboard")
    @login_required
    def dashboard():
        db = get_db(app)

        total_tahanan = db.execute("SELECT COUNT(*) AS c FROM tahanan").fetchone()[0]
        total_sel = db.execute("SELECT COUNT(*) AS c FROM sel").fetchone()[0]

        # Get detention alerts
        detention_alerts = db.execute("""
            SELECT id, nama_tahanan, tanggal_penahanan_akhir, pasal
            FROM tahanan 
            WHERE status = 'ditahan' 
            AND tanggal_penahanan_akhir IS NOT NULL
            AND date(tanggal_penahanan_akhir) <= date('now', '+7 days')
            ORDER BY tanggal_penahanan_akhir ASC
        """).fetchall()

        recent = db.execute(
            """
            SELECT al.activity, al.description, al.created_at, u.nama
            FROM activity_log al
            JOIN users u ON u.id = al.user_id
            ORDER BY al.created_at DESC
            LIMIT 8
            """
        ).fetchall()

        return render_template(
            "dashboard.html",
            total_tahanan=total_tahanan,
            total_sel=total_sel,
            detention_alerts=detention_alerts,
            recent_activities=recent,
        )

    @app.post("/laporan/delete_all")
    @role_required("admin")
    def laporan_delete_all():
        db = get_db(app)
        db.execute("DELETE FROM laporan")
        db.commit()
        log_activity(app, int(session["user_id"]), "Hapus Semua Laporan", "Membersihkan seluruh riwayat laporan")
        flash("Seluruh riwayat laporan telah dihapus.", "success")
        return redirect(url_for("laporan"))

    @app.get("/profil-admin")
    @role_required("admin")
    def profil_admin():
        db = get_db(app)
        user_id = int(session["user_id"])
        user = db.execute(
            "SELECT id, username, nama, nim, role, profile_photo FROM users WHERE id = ?",
            (user_id,),
        ).fetchone()
        if user is None:
            abort(404)
        return render_template("profil_admin.html", user=user)

    @app.route("/profil-admin/edit", methods=["GET", "POST"])
    @role_required("admin")
    def profil_admin_edit():
        db = get_db(app)
        user_id = int(session["user_id"])
        user = db.execute(
            "SELECT id, username, nama, nim, role, profile_photo FROM users WHERE id = ?",
            (user_id,),
        ).fetchone()
        if user is None:
            abort(404)

        if request.method == "POST":
            nama = (request.form.get("nama") or "").strip()
            nim = (request.form.get("nim") or "").strip() or None
            photo_file = request.files.get("profile_photo")

            if not nama:
                flash("Nama lengkap wajib diisi.", "danger")
                return render_template("profil_admin_edit.html", user=user)

            profile_photo = user["profile_photo"]
            if photo_file and (photo_file.filename or "").strip():
                filename = secure_filename(photo_file.filename)
                ext = os.path.splitext(filename)[1].lower()
                allowed_ext = {".png", ".jpg", ".jpeg"}
                if ext not in allowed_ext:
                    flash("Format foto harus PNG/JPG.", "danger")
                    return render_template("profil_admin_edit.html", user=user)

                rel_dir = os.path.join("profile_photos")
                abs_dir = os.path.join(BASE_DIR, "static", rel_dir)
                os.makedirs(abs_dir, exist_ok=True)

                rel_path = os.path.join(rel_dir, f"user_{user_id}_{datetime.utcnow().strftime('%Y%m%d%H%M%S')}{ext}")
                rel_path_url = rel_path.replace(os.sep, "/")
                abs_path = os.path.join(BASE_DIR, "static", rel_path)
                photo_file.save(abs_path)

                if profile_photo:
                    old_abs = os.path.join(BASE_DIR, "static", str(profile_photo).replace("/", os.sep))
                    try:
                        if os.path.exists(old_abs):
                            os.remove(old_abs)
                    except OSError:
                        pass

                profile_photo = rel_path_url

            db.execute(
                "UPDATE users SET nama = ?, nim = ?, profile_photo = ? WHERE id = ?",
                (nama, nim, profile_photo, user_id),
            )
            db.commit()

            session["nama"] = nama
            session["nim"] = nim
            session["profile_photo"] = profile_photo

            log_activity(app, user_id, "Edit Profil Admin", "Admin memperbarui profil")
            flash("Profil admin berhasil diperbarui!", "success")
            return redirect(url_for("profil_admin"))

        return render_template("profil_admin_edit.html", user=user)

    @app.route("/sel", methods=["GET", "POST"])
    @login_required
    def sel_list():
        db = get_db(app)

        if request.method == "POST":
            # Auto-generate nama_sel if not provided (user wants to hide it)
            raw_nama = request.form.get("nama_sel")
            if raw_nama and raw_nama.strip():
                nama_sel = raw_nama.strip()
            else:
                # Generate unique name based on time
                nama_sel = f"Sel-{datetime.utcnow().strftime('%y%m%d%H%M%S')}"

            kapasitas = int(request.form.get("kapasitas") or 1)
            lokasi = (request.form.get("lokasi") or "").strip()
            kondisi = (request.form.get("kondisi") or "baik").strip()

            try:
                cur = db.execute(
                    "INSERT INTO sel (nama_sel, kapasitas, lokasi, kondisi, qr_data, qr_image, created_at) VALUES (?, ?, ?, ?, NULL, NULL, ?)",
                    (nama_sel, kapasitas, lokasi, kondisi, datetime.utcnow().isoformat(timespec="seconds")),
                )
                db.commit()
                ensure_sel_qr(app, db, int(cur.lastrowid))
                log_activity(app, int(session["user_id"]), "Tambah Sel", f"Menambahkan sel: {nama_sel}")
                flash("Data sel berhasil ditambahkan!", "success")
                return redirect(url_for("sel_list"))
            except sqlite3.IntegrityError:
                flash("Nama sel sudah digunakan (internal error).", "danger")

        rows = db.execute(
            """
            SELECT s.*,
                   (SELECT COUNT(*) FROM tahanan t WHERE t.sel_id = s.id AND t.status = 'ditahan') AS jumlah_tahanan
            FROM sel s
            ORDER BY s.nama_sel
            """
        ).fetchall()
        return render_template("sel.html", sel_list=rows)

    @app.get("/sel/<int:sel_id>")
    @login_required
    def sel_detail(sel_id: int):
        db = get_db(app)
        s = db.execute(
            """
            SELECT s.*,
                   (SELECT COUNT(*) FROM tahanan t WHERE t.sel_id = s.id AND t.status = 'ditahan') AS jumlah_tahanan
            FROM sel s
            WHERE s.id = ?
            """,
            (sel_id,),
        ).fetchone()
        if s is None:
            abort(404)

        ensure_sel_qr(app, db, sel_id)
        s = db.execute("SELECT * FROM sel WHERE id = ?", (sel_id,)).fetchone()
        return render_template("sel_detail.html", sel=s)

    @app.route("/sel/<int:sel_id>/edit", methods=["GET", "POST"])
    @login_required
    def sel_edit(sel_id: int):
        db = get_db(app)
        s = db.execute(
            """
            SELECT s.*,
                   (SELECT COUNT(*) FROM tahanan t WHERE t.sel_id = s.id AND t.status = 'ditahan') AS jumlah_tahanan
            FROM sel s
            WHERE s.id = ?
            """,
            (sel_id,),
        ).fetchone()
        if s is None:
            abort(404)

        if request.method == "POST":
            # Keep existing name if not provided
            nama_sel = (request.form.get("nama_sel") or s["nama_sel"]).strip()
            kapasitas = int(request.form.get("kapasitas") or 1)
            lokasi = (request.form.get("lokasi") or "").strip()
            kondisi = (request.form.get("kondisi") or "baik").strip()

            if not nama_sel:
                nama_sel = s["nama_sel"] # Fallback

            if kapasitas < int(s["jumlah_tahanan"]):
                flash("Kapasitas tidak boleh lebih kecil dari jumlah tahanan yang sedang ditahan di sel.", "danger")
            else:
                try:
                    db.execute(
                        "UPDATE sel SET nama_sel = ?, kapasitas = ?, lokasi = ?, kondisi = ? WHERE id = ?",
                        (nama_sel, kapasitas, lokasi, kondisi, sel_id),
                    )
                    db.commit()
                    ensure_sel_qr(app, db, sel_id)
                    log_activity(app, int(session["user_id"]), "Edit Sel", f"Mengubah sel: {nama_sel}")
                    flash("Data sel berhasil diperbarui!", "success")
                    return redirect(url_for("sel_list"))
                except sqlite3.IntegrityError:
                    flash("Nama sel sudah digunakan.", "danger")

        return render_template("sel_edit.html", sel=s)

    @app.post("/sel/<int:sel_id>/delete")
    @login_required
    def sel_delete(sel_id: int):
        db = get_db(app)
        s = db.execute("SELECT id, nama_sel FROM sel WHERE id = ?", (sel_id,)).fetchone()
        if s is None:
            abort(404)

        db.execute("DELETE FROM sel WHERE id = ?", (sel_id,))
        db.commit()
        log_activity(app, int(session["user_id"]), "Hapus Sel", f"Menghapus sel: {s['nama_sel']}")
        flash("Data sel berhasil dihapus.", "success")
        return redirect(url_for("sel_list"))

    @app.route("/tahanan", methods=["GET", "POST"])
    @role_required("admin", "administrasi")
    def tahanan_list():
        db = get_db(app)

        sel = db.execute(
            """
            SELECT s.*,
                   (SELECT COUNT(*) FROM tahanan t WHERE t.sel_id = s.id AND t.status = 'ditahan') AS jumlah_tahanan
            FROM sel s
            ORDER BY s.nama_sel
            """
        ).fetchall()

        if request.method == "POST":
            nama_tahanan = (request.form.get("nama_tahanan") or "").strip()
            no_identitas = (request.form.get("no_identitas") or "").strip()
            jenis_kelamin = request.form.get("jenis_kelamin") or "L"
            umur = int(request.form.get("umur") or 0)
            alamat = (request.form.get("alamat") or "").strip()
            kasus = (request.form.get("kasus") or "").strip()
            pasal = (request.form.get("pasal") or "").strip()
            tanggal_penahanan_akhir = (request.form.get("tanggal_penahanan_akhir") or "").strip()
            tanggal_masuk = request.form.get("tanggal_masuk") or date.today().isoformat()
            status = request.form.get("status") or "ditahan"
            tanggal_keluar = (request.form.get("tanggal_keluar") or "").strip() or None
            no_lp = (request.form.get("no_lp") or "").strip()

            sel_id_raw = (request.form.get("sel_id") or "").strip()
            sel_id = int(sel_id_raw) if sel_id_raw else None

            if not nama_tahanan or not no_identitas or not kasus or not pasal or not tanggal_penahanan_akhir:
                flash("Mohon lengkapi data wajib (nama, no identitas, kasus, pasal, tanggal akhir penahanan).", "danger")
            elif status == "ditahan" and (sel_id is None):
                flash("Tahanan berstatus 'ditahan' harus memiliki sel.", "danger")
            else:
                try:
                    db.execute(
                        """
                        INSERT INTO tahanan
                        (nama_tahanan, no_identitas, jenis_kelamin, umur, alamat, kasus, pasal, tanggal_penahanan_akhir, tanggal_masuk, tanggal_keluar, sel_id, status, created_at, no_lp)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                        """,
                        (
                            nama_tahanan,
                            no_identitas,
                            jenis_kelamin,
                            umur,
                            alamat,
                            kasus,
                            pasal,
                            tanggal_penahanan_akhir,
                            tanggal_masuk,
                            tanggal_keluar,
                            sel_id,
                            status,
                            datetime.utcnow().isoformat(timespec="seconds"),
                            no_lp
                        ),
                    )
                    db.commit()
                    if sel_id:
                        ensure_sel_qr(app, db, sel_id)
                    log_activity(app, int(session["user_id"]), "Tambah Tahanan", f"Menambahkan tahanan: {nama_tahanan}")
                    flash("Data tahanan berhasil ditambahkan!", "success")
                    return redirect(url_for("tahanan_list"))
                except sqlite3.IntegrityError:
                    flash("No. identitas sudah terdaftar.", "danger")

        search_query = request.args.get("q", "").strip()
        
        sql = """
            SELECT t.*, s.nama_sel
            FROM tahanan t
            LEFT JOIN sel s ON s.id = t.sel_id
        """
        params = []
        if search_query:
            sql += " WHERE t.nama_tahanan LIKE ? OR t.no_identitas LIKE ? OR t.kasus LIKE ? OR t.pasal LIKE ? OR t.no_lp LIKE ?"
            params = [f"%{search_query}%"] * 5
        
        sql += " ORDER BY t.tanggal_masuk DESC, t.id DESC"
        
        tahanan_rows = db.execute(sql, params).fetchall()

        tahanan = []
        today_date = date.today()
        for row in tahanan_rows:
            d = dict(row)
            try:
                # Expecting YYYY-MM-DD
                masuk_date = datetime.strptime(d['tanggal_masuk'], '%Y-%m-%d').date()
                delta = (today_date - masuk_date).days
                d['lama_hari'] = delta if delta >= 0 else 0
            except (ValueError, TypeError):
                d['lama_hari'] = 0
            tahanan.append(d)

        return render_template("tahanan.html", tahanan_list=tahanan, sel_list=sel, search_query=search_query)

    @app.route("/tahanan/<int:tahanan_id>/edit", methods=["GET", "POST"])
    @role_required("admin", "administrasi")
    def tahanan_edit(tahanan_id: int):
        db = get_db(app)
        t = db.execute("SELECT * FROM tahanan WHERE id = ?", (tahanan_id,)).fetchone()
        if t is None:
            abort(404)

        sel = db.execute(
            """
            SELECT s.*,
                   (SELECT COUNT(*) FROM tahanan tt WHERE tt.sel_id = s.id AND tt.status = 'ditahan') AS jumlah_tahanan
            FROM sel s
            ORDER BY s.nama_sel
            """
        ).fetchall()

        if request.method == "POST":
            nama_tahanan = (request.form.get("nama_tahanan") or "").strip()
            no_identitas = (request.form.get("no_identitas") or "").strip()
            jenis_kelamin = request.form.get("jenis_kelamin") or "L"
            umur = int(request.form.get("umur") or 0)
            alamat = (request.form.get("alamat") or "").strip()
            kasus = (request.form.get("kasus") or "").strip()
            pasal = (request.form.get("pasal") or "").strip()
            tanggal_penahanan_akhir = (request.form.get("tanggal_penahanan_akhir") or "").strip()
            tanggal_masuk = request.form.get("tanggal_masuk") or date.today().isoformat()
            status = request.form.get("status") or "ditahan"
            tanggal_keluar = (request.form.get("tanggal_keluar") or "").strip() or None
            no_lp = (request.form.get("no_lp") or "").strip()

            sel_id_raw = (request.form.get("sel_id") or "").strip()
            sel_id = int(sel_id_raw) if sel_id_raw else None

            # Relaxed validation to allow easier edits as per user request
            # We still ensure NIK/Nama are at least processed, but we won't block on every field.
            
            # if not nama_tahanan or not no_identitas:
            #    flash("Nama dan No. Identitas wajib diisi.", "danger")
            # else:
            try:
                db.execute(
                    """
                    UPDATE tahanan
                    SET nama_tahanan = ?,
                        no_identitas = ?,
                        jenis_kelamin = ?,
                        umur = ?,
                        alamat = ?,
                        kasus = ?,
                        pasal = ?,
                        tanggal_penahanan_akhir = ?,
                        tanggal_masuk = ?,
                        tanggal_keluar = ?,
                        sel_id = ?,
                        status = ?,
                        no_lp = ?
                    WHERE id = ?
                    """,
                    (
                        nama_tahanan,
                        no_identitas,
                        jenis_kelamin,
                        umur,
                        alamat,
                        kasus,
                        pasal,
                        tanggal_penahanan_akhir,
                        tanggal_masuk,
                        tanggal_keluar,
                        sel_id,
                        status,
                        no_lp,
                        tahanan_id,
                    ),
                )
                db.commit()
                if sel_id:
                    ensure_sel_qr(app, db, sel_id)
                # Also update old cell if it changed
                if t["sel_id"] and t["sel_id"] != sel_id:
                    ensure_sel_qr(app, db, int(t["sel_id"]))
                log_activity(app, int(session["user_id"]), "Edit Tahanan", f"Mengubah tahanan: {nama_tahanan}")
                flash("Data tahanan berhasil diperbarui!", "success")
                return redirect(url_for("tahanan_list"))
            except sqlite3.IntegrityError:
                flash("No. identitas sudah terdaftar.", "danger")

        return render_template("tahanan_edit.html", tahanan=t, sel_list=sel)

    @app.post("/tahanan/<int:tahanan_id>/delete")
    @role_required("admin", "administrasi")
    def tahanan_delete(tahanan_id: int):
        db = get_db(app)
        t = db.execute("SELECT id, nama_tahanan, sel_id FROM tahanan WHERE id = ?", (tahanan_id,)).fetchone()
        if t is None:
            abort(404)

        db.execute("DELETE FROM tahanan WHERE id = ?", (tahanan_id,))
        db.commit()
        if t["sel_id"]:
            ensure_sel_qr(app, db, int(t["sel_id"]))
        log_activity(app, int(session["user_id"]), "Hapus Tahanan", f"Menghapus tahanan: {t['nama_tahanan']}")
        flash("Data tahanan berhasil dihapus.", "success")
        return redirect(url_for("tahanan_list"))

    @app.route("/monitoring", methods=["GET", "POST"])
    @login_required
    def monitoring():
        db = get_db(app)
        sel = db.execute("SELECT id, nama_sel FROM sel ORDER BY nama_sel").fetchall()

        if request.method == "POST":
            sel_id = int(request.form.get("sel_id") or 0)
            kondisi_sel = request.form.get("kondisi_sel") or "baik"
            kebersihan = request.form.get("kebersihan") or "bersih"
            keamanan = request.form.get("keamanan") or "aman"
            catatan = (request.form.get("catatan") or "").strip()

            if sel_id <= 0:
                flash("Pilih sel terlebih dahulu.", "danger")
            else:
                db.execute(
                    """
                    INSERT INTO monitoring_sel (sel_id, user_id, kondisi_sel, kebersihan, keamanan, catatan, foto, created_at)
                    VALUES (?, ?, ?, ?, ?, ?, NULL, ?)
                    """,
                    (
                        sel_id,
                        int(session["user_id"]),
                        kondisi_sel,
                        kebersihan,
                        keamanan,
                        catatan,
                        datetime.utcnow().isoformat(timespec="seconds"),
                    ),
                )
                db.commit()
                log_activity(app, int(session["user_id"]), "Monitoring Sel", f"Monitoring sel ID: {sel_id}")
                flash("Data monitoring berhasil disimpan!", "success")
                return redirect(url_for("monitoring"))

        recent = db.execute(
            """
            SELECT ms.*, s.nama_sel, u.nama AS petugas
            FROM monitoring_sel ms
            JOIN sel s ON s.id = ms.sel_id
            JOIN users u ON u.id = ms.user_id
            ORDER BY ms.created_at DESC
            LIMIT 15
            """
        ).fetchall()

        return render_template("monitoring.html", sel_list=sel, recent_monitoring=recent)

    @app.route("/laporan", methods=["GET", "POST"])
    @login_required
    def laporan():
        db = get_db(app)

        if request.method == "POST":
            # Default values
            jenis_laporan = "harian" 
            periode_mulai = request.form.get("periode_mulai") or date.today().isoformat()
            periode_selesai = request.form.get("periode_selesai") or date.today().isoformat()
            keterangan = (request.form.get("keterangan") or "").strip()

            # Validate dates
            try:
                mulai_date = datetime.strptime(periode_mulai, "%Y-%m-%d").date()
                selesai_date = datetime.strptime(periode_selesai, "%Y-%m-%d").date()
                
                if mulai_date > selesai_date:
                    flash("Tanggal mulai tidak boleh lebih besar dari tanggal selesai!", "danger")
                    return redirect(url_for("laporan"))
            except ValueError:
                flash("Format tanggal tidak valid!", "danger")
                return redirect(url_for("laporan"))

            # 1. Total Tahanan Saat Ini (Stock)
            jumlah_tahanan_saat_ini = db.execute("SELECT COUNT(*) AS c FROM tahanan WHERE status = 'ditahan'").fetchone()["c"]
            
            # 2. Data Tahanan Masuk (Detailed List)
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

            # 3. Data Tahanan Keluar (Detailed List)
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

            db.execute(
                """
                INSERT INTO laporan (jenis_laporan, periode_mulai, periode_selesai, total_tahanan, total_tahanan_keluar, total_sel, user_id, file_laporan, created_at, data_tahanan_masuk, data_tahanan_keluar, jumlah_tahanan_saat_ini, keterangan)
                VALUES (?, ?, ?, ?, ?, ?, ?, NULL, ?, ?, ?, ?, ?)
                """,
                (
                    jenis_laporan,
                    periode_mulai,
                    periode_selesai,
                    total_tahanan_masuk_count,
                    total_tahanan_keluar_count,
                    total_sel,
                    int(session["user_id"]),
                    datetime.utcnow().isoformat(timespec="seconds"),
                    data_tahanan_masuk,
                    data_tahanan_keluar,
                    jumlah_tahanan_saat_ini,
                    keterangan
                ),
            )
            db.commit()
            log_activity(
                app,
                int(session["user_id"]),
                "Generate Laporan",
                f"Generate laporan periode {periode_mulai} - {periode_selesai}",
            )
            
            # Enhanced success message with summary
            flash(
                f"Laporan berhasil dibuat! Masuk: {total_tahanan_masuk_count} orang, Keluar: {total_tahanan_keluar_count} orang, Saat ini: {jumlah_tahanan_saat_ini} orang",
                "success"
            )
            return redirect(url_for("laporan"))

        reports = db.execute(
            """
            SELECT l.*, u.nama AS pembuat
            FROM laporan l
            JOIN users u ON u.id = l.user_id
            ORDER BY l.created_at DESC
            LIMIT 15
            """
        ).fetchall()

        return render_template(
            "laporan.html",
            recent_reports=reports,
            today=date.today().isoformat()
        )


    @app.route("/users", methods=["GET"])
    @role_required("admin")
    def user_list():
        db = get_db(app)
        users = db.execute("SELECT * FROM users ORDER BY role, nama").fetchall()
        return render_template("users.html", users=users, edit_user=None)

    @app.post("/users/add")
    @role_required("admin")
    def user_add():
        db = get_db(app)
        nama = (request.form.get("nama") or "").strip()
        nim = (request.form.get("nim") or "").strip() or None
        username = (request.form.get("username") or "").strip()
        password = request.form.get("password") or ""
        role = request.form.get("role") or "petugas_jaga"

        if not nama or not username or not password:
            flash("Nama, Username, dan Password wajib diisi.", "danger")
            return redirect(url_for("user_list"))

        try:
            db.execute(
                "INSERT INTO users (username, password_hash, nama, nim, role, status, created_at) VALUES (?, ?, ?, ?, ?, 'active', ?)",
                (
                    username,
                    generate_password_hash(password),
                    nama,
                    nim,
                    role,
                    datetime.utcnow().isoformat(timespec="seconds"),
                ),
            )
            db.commit()
            
            # Auto generate QR for new user
            new_user = db.execute("SELECT id FROM users WHERE username = ?", (username,)).fetchone()
            if new_user:
                ensure_user_qr(app, db, int(new_user["id"]))

            log_activity(app, int(session["user_id"]), "Tambah User", f"Menambahkan user: {username} ({role})")
            flash("User berhasil ditambahkan!", "success")
        except sqlite3.IntegrityError:
            flash("Username sudah digunakan.", "danger")

        return redirect(url_for("user_list"))

    @app.route("/users/<int:user_id>/edit", methods=["GET", "POST"])
    @role_required("admin")
    def user_edit(user_id: int):
        db = get_db(app)
        target_user = db.execute("SELECT * FROM users WHERE id = ?", (user_id,)).fetchone()
        if target_user is None:
            abort(404)

        if request.method == "POST":
            nama = (request.form.get("nama") or "").strip()
            nim = (request.form.get("nim") or "").strip() or None
            username = (request.form.get("username") or "").strip()
            password = request.form.get("password") or ""
            role = request.form.get("role") or target_user["role"]

            if not nama or not username:
                flash("Nama dan Username wajib diisi.", "danger")
                return redirect(url_for("user_edit", user_id=user_id))

            try:
                if password.strip():
                    db.execute(
                        "UPDATE users SET nama = ?, nim = ?, username = ?, role = ?, password_hash = ? WHERE id = ?",
                        (nama, nim, username, role, generate_password_hash(password), user_id),
                    )
                else:
                    db.execute(
                        "UPDATE users SET nama = ?, nim = ?, username = ?, role = ? WHERE id = ?",
                        (nama, nim, username, role, user_id),
                    )
                db.commit()
                log_activity(app, int(session["user_id"]), "Edit User", f"Mengubah user: {username}")
                flash("User berhasil diperbarui!", "success")
                return redirect(url_for("user_list"))
            except sqlite3.IntegrityError:
                flash("Username sudah digunakan.", "danger")
                return redirect(url_for("user_edit", user_id=user_id))

        users = db.execute("SELECT * FROM users ORDER BY role, nama").fetchall()
        return render_template("users.html", users=users, edit_user=target_user)

    @app.post("/users/<int:user_id>/delete")
    @role_required("admin")
    def user_delete(user_id: int):
        if user_id == int(session["user_id"]):
            flash("Anda tidak dapat menghapus akun sendiri.", "warning")
            return redirect(url_for("user_list"))
            
        db = get_db(app)
        u = db.execute("SELECT username FROM users WHERE id = ?", (user_id,)).fetchone()
        if u:
            db.execute("DELETE FROM users WHERE id = ?", (user_id,))
            db.commit()
            log_activity(app, int(session["user_id"]), "Hapus User", f"Menghapus user: {u['username']}")
            flash("User berhasil dihapus.", "success")
        
        return redirect(url_for("user_list"))


app = create_app()

if __name__ == "__main__":
    app.run(debug=True)
