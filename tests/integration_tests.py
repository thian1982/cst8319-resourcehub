"""Runs the real PHP pages against a temporary MariaDB from XAMPP and checks the database after each step."""
import concurrent.futures
import contextlib
import datetime as dt
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import shutil
import socket
import struct
import subprocess as sp
import tempfile
import threading
import time
import urllib.error
import urllib.parse
import urllib.request
import zlib
from database_checks import check_fixture_install

ROOT = Path(__file__).resolve().parents[1]
XAMPP = Path(os.environ.get("XAMPP_ROOT", "C:/xampp"))
BIN = XAMPP / "mysql/bin"
PHP = str(XAMPP / "php/php.exe")


def port():
    with socket.socket() as s:
        s.bind(("127.0.0.1", 0))
        return s.getsockname()[1]


def stop(proc):
    if proc.poll() is None:
        proc.terminate()
    proc.wait(timeout=15)


def ready(proc, number):
    for _ in range(150):
        if proc.poll() is not None:
            raise RuntimeError("Test server exited during startup")
        try:
            with socket.create_connection(("127.0.0.1", number), timeout=.2):
                return
        except OSError:
            time.sleep(.1)
    raise RuntimeError("Test server did not start")


def client():
    return urllib.request.build_opener(urllib.request.ProxyHandler({}),
        urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))


def page(opener, base, path, form=None):
    data = urllib.parse.urlencode(form).encode() if form is not None else None
    with opener.open(base + path, data, timeout=15) as response:
        return response.read().decode()


def token(html):
    return re.search(r'name="csrf_token" value="([^"]+)"', html)[1]


def upload(opener, base, path, fields, files):
    boundary = secrets.token_hex(12)
    body = b""
    for name, value in fields.items():
        body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{value}\r\n'.encode()
    for name, (filename, data, ctype) in files.items():
        body += (f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{filename}"\r\n'
                 f'Content-Type: {ctype}\r\n\r\n').encode() + data + b"\r\n"
    body += f"--{boundary}--\r\n".encode()
    request = urllib.request.Request(base + path, body, {"Content-Type": f"multipart/form-data; boundary={boundary}"})
    with opener.open(request, timeout=15) as response:
        return response.read().decode()


def tiny_png():
    def chunk(kind, data):
        return struct.pack(">I", len(data)) + kind + data + struct.pack(">I", zlib.crc32(kind + data))
    return (b"\x89PNG\r\n\x1a\n" + chunk(b"IHDR", struct.pack(">IIBBBBB", 1, 1, 8, 2, 0, 0, 0))
            + chunk(b"IDAT", zlib.compress(b"\x00\x10\x60\xf0")) + chunk(b"IEND", b""))


def check(label, condition):
    if not condition:
        raise AssertionError(label)
    print("PASS:", label, flush=True)


def main():
    with tempfile.TemporaryDirectory(prefix="rh-tests-") as folder, contextlib.ExitStack() as cleanup:
        tmp = Path(folder)
        data = tmp / "mysql"
        dbport = port()
        secret = secrets.token_hex(16)
        sp.run([BIN / "mysql_install_db.exe", f"--datadir={data}", f"--password={secret}",
                f"--port={dbport}"], check=True, stdout=sp.DEVNULL, cwd=tmp)
        db = sp.Popen([BIN / "mysqld.exe", "--no-defaults", f"--basedir={XAMPP/'mysql'}",
                       f"--datadir={data}", "--bind-address=127.0.0.1", f"--port={dbport}"],
                      cwd=tmp, stdout=sp.DEVNULL, stderr=sp.DEVNULL)
        cleanup.callback(stop, db)
        ready(db, dbport)
        dbcmd = [BIN / "mysql.exe", "--no-defaults", "--protocol=tcp", "-h127.0.0.1",
                 f"-P{dbport}", "-uroot", "-N", "-B"]

        def sql(statement):
            return sp.run(dbcmd, input=statement, text=True, capture_output=True,
                          env={**os.environ, "MYSQL_PWD": secret}, check=True).stdout.strip()

        # Verify the server identity BEFORE any DDL, even though we use a random port/password.
        check("database belongs to this temporary directory", Path(sql("SELECT @@datadir")).resolve() == data.resolve())
        check_fixture_install(ROOT, sql, check)
        sql("CREATE DATABASE cst8319;" + (ROOT/"database/schema.sql").read_text())
        hashed = sp.check_output([PHP, "-n", "-r", "echo password_hash('fixture-pass', PASSWORD_DEFAULT);"], text=True)
        sql("USE cst8319; INSERT INTO categories(name) VALUES ('Projectors');"
            "INSERT INTO resources(category_id,name,location) VALUES(1,'Fixture projector','Lab');"
            "INSERT INTO users(full_name,email,password_hash) VALUES " +
            ",".join(f"('User {i}','u{i}@example.test','{hashed}')" for i in (1,2)) + ";")

        # Copy only public application source plus the non-secret loader. Never copy config/.
        for pattern in ("*.php", "*.css"):
            for src in (ROOT/"public").rglob(pattern):
                dest = tmp / src.relative_to(ROOT)
                dest.parent.mkdir(parents=True, exist_ok=True)
                shutil.copyfile(src, dest)
        shutil.copytree(ROOT/"src", tmp/"src")
        (tmp/"config").mkdir()
        shutil.copyfile(ROOT/"config/database.php", tmp/"config/database.php")
        (tmp/"config/database.local.php").write_text(
            f"<?php return ['host'=>'127.0.0.1','port'=>{dbport},'database'=>'cst8319',"
            f"'username'=>'root','password'=>'{secret}','charset'=>'utf8mb4'];")
        bases = []
        for _ in range(2):
            n = port()
            proc = sp.Popen([PHP, "-d", f'session.save_path="{tmp}"', "-S", f"127.0.0.1:{n}",
                             "-t", str(tmp/"public")], cwd=tmp, stdout=sp.DEVNULL, stderr=sp.DEVNULL)
            cleanup.callback(stop, proc)
            ready(proc, n)
            bases.append(f"http://127.0.0.1:{n}")
        users = [client(), client()]
        tokens = []
        detail = "/resource-details.php?id=1"
        for i, (user, base) in enumerate(zip(users, bases), 1):
            login = page(user, base, "/login.php")
            home = page(user, base, "/login.php", {"email":f"u{i}@example.test","password":"fixture-pass",
                                                   "csrf_token":token(login)})
            check(f"user {i} authenticated", "Logout" in home)
            tokens.append(token(page(user, base, detail)))
        day = str(dt.date.today()+dt.timedelta(days=7))
        def book(i, start, end, action="reserve"):
            return page(users[i], bases[i], detail, dict(start_date=day, end_date=day,
                start_time=start, end_time=end, booking_action=action, csrf_token=tokens[i]))
        def count(where="1"):
            return int(sql("USE cst8319; SELECT COUNT(*) FROM reservations WHERE "+where))
        check("availability lookup creates no reservation", "Available!" in book(0,"10:00","11:00","check") and count()==0)
        check("valid booking persisted", "Reservation confirmed." in book(0,"10:00","11:00") and count()==1)
        check("overlap rejected", "already reserved" in book(1,"10:30","11:30") and count()==1)
        check("back-to-back accepted", "Reservation confirmed." in book(1,"11:00","12:00") and count()==2)
        check("invalid interval rejected", "end must be after" in book(0,"14:00","13:00") and count()==2)
        history = "/my-reservations.php"
        def cancel(i):
            return page(users[i], bases[i], history, dict(csrf_token=tokens[i], action="cancel", reservation_id=1))
        check("other user cannot cancel", "cannot be cancelled" in cancel(1) and count("status='active'")==2)
        check("owner cancellation retained in history", "Reservation cancelled successfully" in cancel(0)
              and count("reservation_id=1 AND status='cancelled' AND cancelled_at IS NOT NULL")==1)
        check("released slot can be rebooked", "Reservation confirmed." in book(1,"10:00","11:00"))
        barrier=threading.Barrier(2)
        def race(i):
            barrier.wait(timeout=5)
            return book(i,"14:00","15:00")
        with concurrent.futures.ThreadPoolExecutor(2) as pool:
            outcomes=list(pool.map(race,[0,1]))
        check("concurrent requests: one success, one conflict, one active row",
              sum("Reservation confirmed." in r for r in outcomes)==1 and
              sum("already reserved" in r for r in outcomes)==1 and
              count(f"start_datetime='{day} 14:00:00' AND status='active'")==1)
        sql("USE cst8319; INSERT INTO reservations(user_id,resource_id,start_datetime,end_datetime) "
            "VALUES(1,1,NOW()-INTERVAL 2 DAY,NOW()-INTERVAL 1 DAY)")
        check("expired active booking counts as completed on both pages",
              "Completed</div><strong>1</strong>" in page(users[0],bases[0],"/profile.php") and
              'data-status="Completed"' in page(users[0],bases[0],history))
        home = page(users[0],bases[0],"/")
        check("homepage renders database category, resource and real detail link",
              "Fixture projector" in home and "resource-details.php?id=1" in home and
              "resources.php?category=Projectors" in home and "Sample catalogue" not in home)
        catalogue = page(users[0],bases[0],"/resources.php?category=Projectors&q=Fixture")
        check("catalogue receives homepage query and category",
              'value="Fixture"' in catalogue and 'value="Projectors" selected' in catalogue and 'id="statusSelect"' in catalogue)
        filtered = page(users[0],bases[0],"/resources.php?category=Projectors&q=A%26B&status=maintenance")
        check("shared catalogue URL restores encoded search, category and status",
              'value="A&amp;B"' in filtered and 'value="Projectors" selected' in filtered
              and 'value="maintenance" selected' in filtered)
        invalid = page(users[0],bases[0],"/resources.php?status%5B%5D=bad&category=unknown")
        check("invalid status and category fall back to unfiltered controls",
              'value="available" selected' not in invalid and 'value="maintenance" selected' not in invalid
              and 'value="Projectors" selected' not in invalid)
        def status_code(opener, base, path):
            try:
                with opener.open(base + path, timeout=15) as response:
                    return response.status
            except urllib.error.HTTPError as error:
                return error.code
        check("visitor gets 403 on an admin page", status_code(client(), bases[0], "/admin/admin-dashboard.php") == 403)
        check("regular user gets 403 on an admin page", status_code(users[0], bases[0], "/admin/admin-users.php") == 403)
        third = client()
        third_login = page(third, bases[0], "/login.php")
        signed_in = page(third, bases[0], "/login.php", {"email":"u1@example.test","password":"fixture-pass",
                                                        "csrf_token":token(third_login)})
        after_logout = page(third, bases[0], "/logout.php", {"csrf_token":token(signed_in)})
        check("logout ends the session", "Sign In" in after_logout and "Logout" not in page(third, bases[0], "/"))
        sql(f"USE cst8319; INSERT INTO users(full_name,email,password_hash,role) VALUES('Admin','admin@example.test','{hashed}','admin')")
        admin=client()
        page(admin,bases[0],"/login.php",dict(csrf_token=token(page(admin,bases[0],"/login.php")),
             email="admin@example.test",password="fixture-pass"))
        def admin_action(module, **fields):
            path="/admin/admin-"+module+".php"
            csrf=token(page(admin,bases[0],path))
            return page(admin,bases[0],path,dict(csrf_token=csrf,**fields))
        admin_action("categories",action="add",name="Test tools",description="Fixture")
        admin_action("resources",name="Fixture drill",category_id=2,location="Test room",status="available")
        check("admin creates category and resource",sql("SELECT COUNT(*) FROM cst8319.resources WHERE category_id=2 AND name='Fixture drill'")=="1")
        admin_action("categories",action="remove",category_id=2)
        check("assigned category protected",sql("SELECT COUNT(*) FROM cst8319.categories WHERE category_id=2")=="1")
        admin_action("categories",action="add",name="Unused category",description="")
        admin_action("categories",action="remove",category_id=3)
        check("unused category removable",sql("SELECT COUNT(*) FROM cst8319.categories WHERE category_id=3")=="0")
        admin_action("users",action="create",full_name="Test account",email="new@example.test",
                     role="user",account_status="active",password="fixture-password")
        check("admin creates account",sql("SELECT COUNT(*) FROM cst8319.users WHERE email='new@example.test'")=="1")
        admin_action("maintenance",action="create",resource_id=2,note="Inspect equipment")
        check("maintenance blocks bookings",sql("SELECT status FROM cst8319.resources WHERE resource_id=2")=="maintenance" and
              'cannot be reserved' in page(users[0],bases[0],"/resource-details.php?id=2"))
        admin_action("resources",resource_id=2,name="Fixture drill",category_id=2,location="Test room",status="available")
        check("editor cannot bypass open maintenance",sql("SELECT status FROM cst8319.resources WHERE resource_id=2")=="maintenance")
        admin_action("maintenance",action="complete",maintenance_note_id=1)
        check("completed repair restores availability",sql("SELECT status FROM cst8319.resources WHERE resource_id=2")=="available")
        admin_action("reservations",action="create",resource_id=2,user_id=1,
                     start_datetime=day+"T16:00",end_datetime=day+"T17:00")
        check("admin books available resource", count("resource_id=2 AND status='active'")==1)
        rid=sql("SELECT reservation_id FROM cst8319.reservations WHERE resource_id=2")
        admin_action("reservations",action="cancel",reservation_id=rid)
        check("admin cancels booking",count("resource_id=2 AND status='cancelled'")==1)

        def admin_book(start, end):
            return admin_action("reservations",action="create",resource_id=1,user_id=1,
                                start_datetime=day+"T"+start,end_datetime=day+"T"+end)
        check("user holds slot before admin attempts overlap",
              "Reservation confirmed." in book(1,"17:00","18:00"))
        check("admin cannot overlap user booking",
              "already has an overlapping active reservation" in admin_book("17:30","18:30")
              and count(f"resource_id=1 AND start_datetime>='{day} 17:00' AND status='active'")==1)
        check("admin can book immediately after user's slot",
              "Reservation created successfully" in admin_book("18:00","19:00"))
        check("user cannot overlap admin booking",
              "already reserved" in book(1,"18:30","19:30")
              and count(f"resource_id=1 AND start_datetime>='{day} 18:00' AND status='active'")==1)

        # Admin runs on server 0; user 2 runs on server 1 with a different session.
        cross_gate = threading.Barrier(2)
        def cross_race(i):
            cross_gate.wait(timeout=5)
            return admin_book("20:00","21:00") if i == 0 else book(1,"20:00","21:00")
        with concurrent.futures.ThreadPoolExecutor(2) as pool:
            admin_reply, user_reply = pool.map(cross_race,[0,1])
        check("admin/user race yields one winner, one conflict, and one stored booking",
              (("Reservation created successfully" in admin_reply and "already reserved" in user_reply)
               or ("already has an overlapping active reservation" in admin_reply and "Reservation confirmed." in user_reply))
              and count(f"resource_id=1 AND start_datetime='{day} 20:00' AND status='active'")==1)

        check("maintenance list filters by status",
              "MNT-1<" in page(admin,bases[0],"/admin/admin-maintenance.php?status=completed")
              and "MNT-1<" not in page(admin,bases[0],"/admin/admin-maintenance.php?status=open"))
        sql("USE cst8319; INSERT INTO reservations(user_id,resource_id,start_datetime,end_datetime,status) VALUES " +
            ",".join(f"(1,1,NOW()-INTERVAL {d} DAY,NOW()-INTERVAL {d} DAY+INTERVAL 1 HOUR,'cancelled')" for d in range(1,26)))
        def ids(html):
            return set(re.findall(r"RES-(\d+)</td>", html))
        first, second = (page(admin,bases[0],f"/admin/admin-reservations.php?page={n}") for n in (1,2))
        check("admin reservations are paged 20 at a time",
              len(ids(first))==20 and ids(second) and ids(first).isdisjoint(ids(second))
              and f"of {count()} reservations" in first)
        check("admin reservation search finds a booking by its ID",
              ids(page(admin,bases[0],"/admin/admin-reservations.php?q=RES-1"))=={"1"})
        dashboard = page(admin,bases[0],"/admin/admin-dashboard.php")
        check("dashboard shows totals and the 10 latest bookings", "Registered Users" in dashboard and len(ids(dashboard))==10)

        def sign_in(email, password):
            o = client()
            return page(o,bases[0],"/login.php",{"email":email,"password":password,
                                                 "csrf_token":token(page(o,bases[0],"/login.php"))})
        def profile(i, **fields):
            csrf = token(page(users[i],bases[i],"/profile.php"))
            return page(users[i],bases[i],"/profile.php",dict(csrf_token=csrf,**fields))
        check("user updates their own name and email",
              "Your profile was updated." in profile(1,action="profile",full_name="User Two Renamed",email="u2new@example.test")
              and sql("SELECT full_name FROM cst8319.users WHERE email='u2new@example.test'")=="User Two Renamed")
        check("profile email cannot belong to another account",
              "already used by another account" in profile(1,action="profile",full_name="User Two",email="u1@example.test")
              and sql("SELECT COUNT(*) FROM cst8319.users WHERE email='u1@example.test'")=="1")
        check("wrong current password is refused",
              "current password is incorrect" in profile(1,action="password",current_password="nope",
                                                         new_password="brand-new-pass-1",confirm_password="brand-new-pass-1"))
        check("password change works and the old password stops working",
              "Your password was changed." in profile(1,action="password",current_password="fixture-pass",
                                                      new_password="brand-new-pass-1",confirm_password="brand-new-pass-1")
              and "Logout" in sign_in("u2new@example.test","brand-new-pass-1")
              and "Logout" not in sign_in("u2new@example.test","fixture-pass"))
        admin_id = sql("SELECT user_id FROM cst8319.users WHERE email='admin@example.test'")
        check("admin cannot deactivate their own account",
              "cannot remove your own" in admin_action("users",action="update",user_id=admin_id,full_name="Admin",
                                                       email="admin@example.test",role="admin",account_status="inactive")
              and sql(f"SELECT account_status FROM cst8319.users WHERE user_id={admin_id}")=="active")
        new_id = sql("SELECT user_id FROM cst8319.users WHERE email='new@example.test'")
        admin_action("users",action="update",user_id=new_id,full_name="Test account",email="new@example.test",
                     role="user",account_status="active",password="reset-by-admin-1")
        check("admin can set a new password for a user", "Logout" in sign_in("new@example.test","reset-by-admin-1"))

        admin_action("categories",action="edit",category_id=1,name="Projectors",description="Renamed in test")
        check("admin edits a category", sql("SELECT description FROM cst8319.categories WHERE category_id=1")=="Renamed in test")
        projector = dict(resource_id=1,name="Fixture projector",category_id=1,location="Lab",status="available")
        def save_photo(files, **extra):
            csrf = token(page(admin,bases[0],"/admin/admin-resources.php"))
            return upload(admin,bases[0],"/admin/admin-resources.php",dict(csrf_token=csrf,**projector,**extra),files)
        save_photo({"image":("projector.png",tiny_png(),"image/png")})
        photo = sql("SELECT image_path FROM cst8319.resources WHERE resource_id=1")
        check("admin uploads a resource photo and it shows on the details page",
              re.fullmatch(r"uploads/resources/[0-9a-f]{32}\.png", photo) and (tmp/"public"/photo).is_file()
              and f'src="/{photo}" alt="Photo of Fixture projector"' in page(users[0],bases[0],detail))
        check("a script pretending to be a photo is refused",
              "must be JPG, PNG or WebP" in save_photo({"image":("shell.png",b"<?php echo 1; ?>","image/png")})
              and sql("SELECT image_path FROM cst8319.resources WHERE resource_id=1")==photo)
        save_photo({}, remove_image="1")
        check("removing the photo clears it and deletes the file",
              sql("SELECT image_path IS NULL FROM cst8319.resources WHERE resource_id=1")=="1" and not (tmp/"public"/photo).exists())

        sql("USE cst8319; INSERT INTO resources(category_id,name,location,status) VALUES " +
            ",".join(f"(1,'Paged item {n:02d}','Lab','{'maintenance' if n == 12 else 'available'}')" for n in range(1,13)))
        def names(html):
            return re.findall(r"<h3 class=\"mt-2\">(Paged item \d+)</h3>", html)
        first, second = (page(users[0],bases[0],f"/resources.php?q=Paged&page={n}") for n in (1,2))
        check("catalogue search runs on the server and shows 9 per page",
              len(names(first))==9 and len(names(second))==3 and not set(names(first)) & set(names(second))
              and "Showing 10–12 of 12 resources" in second and 'href="?q=Paged&amp;page=1"' in second)
        check("catalogue status filter keeps working with paging",
              names(page(users[0],bases[0],"/resources.php?q=Paged&status=maintenance"))==["Paged item 12"])
        check("every page has a skip link to the main content",
              all('href="#main"' in html and 'id="main"' in html for html in
                  (page(users[0],bases[0],p) for p in ("/","/resources.php",detail,"/my-reservations.php","/profile.php")))
              and 'id="main"' in page(admin,bases[0],"/admin/admin-dashboard.php"))


if __name__ == "__main__":
    main()
