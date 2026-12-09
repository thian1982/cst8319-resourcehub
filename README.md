# ResourceHub

ResourceHub is a web app for booking shared equipment and rooms (projectors, laptops, cameras, meeting rooms). Users browse the catalogue and reserve a time slot, and the server refuses any booking that overlaps another active booking for the same item. Administrators manage users, categories, resources, maintenance and all reservations.

CST8319 Software Development Project, Group 1 (Algonquin College), Fall 2026.

Built with PHP 8, MySQL/MariaDB (through PDO), Bootstrap 5 and plain JavaScript. No framework and no Composer packages, so it runs on XAMPP or any normal PHP host.

Live site: **[add the final hosting URL here]**

## Features (v1.0)

User side:
- Log in and log out (an admin creates every account, there is no sign-up page)
- Home page with categories and featured resources
- Catalogue with search, category filter and status filter, 9 resources per page
- Resource details page with a photo, "Check Availability" and "Reserve Now"
- Conflict check: overlapping bookings are refused, back-to-back bookings are allowed, and two people booking the same slot at the same moment can't both win
- My Reservations: upcoming, in progress, completed and cancelled bookings, and cancelling an upcoming one
- My Profile: booking totals, edit your name and email, change your password

Admin side (all pages return 403 for visitors and regular users):
- Dashboard with totals and the 10 latest bookings
- Users: add accounts, change role or status, set a new password. You can't deactivate yourself and the last active admin can't be removed
- Categories: add, edit, and remove categories that no resource uses
- Resources: add and edit resources, upload a photo (JPG, PNG or WebP, max 2 MB)
- Maintenance: start a repair (the item can't be booked until it's finished) and mark it completed
- Reservations: book for any active user, cancel any active booking, search and filter, 20 per page

## Folder structure

```
config/          database.php (the PDO connection) and database.example.php (copy it to database.local.php)
database/        schema.sql (tables), demo-fixtures.sql (demo data), query.sql (useful queries),
                 explain-check.sql (index check), migrations/ (changes for an existing database),
                 data.sql (older sample data from Demo 2)
docs/diagrams/   class diagram and request flow (PNG + Graphviz source)
public/          the website. Point the web server here.
  includes/      session + CSRF helpers (auth.php), navbar, footer, admin sidebar, page links
  admin/         admin pages and the admin access check (_auth.php)
  uploads/       resource photos (uploaded files are not committed)
src/             the PHP classes the pages use
  Models/        User, Category, Resource, Reservation, MaintenanceNote, Pager
  Repositories/  all SQL: User, Category, Resource, Reservation and Maintenance repositories
  Services/      AuthService, ReservationService, MaintenanceService, UserService, ResourceService
  bootstrap.php  loads the classes automatically
scripts/         test_database.php (checks your database connection)
tests/           test_models.php (unit tests), integration_tests.py (full tests against a temporary database)
```

How a request flows: a page in `public/` reads the form, calls a service in `src/Services/` (or a repository for simple reads), the service applies the rules and uses a repository in `src/Repositories/` for the SQL, and the repository returns model objects from `src/Models/`. Only repositories talk to the database. See `docs/diagrams/`.

## Run it on your own computer (XAMPP, Windows)

You need XAMPP with PHP 8.1 or newer. Nothing else.

1. **Get the code.** Clone the repo (or extract the ZIP) into a folder that is NOT inside `htdocs`, for example `Documents\ResourceHub`.
2. **Start Apache and MySQL** in the XAMPP Control Panel. Apache is only needed for phpMyAdmin.
3. **Create the database.** Open http://localhost/phpmyadmin, click *New*, and create a database called `cst8319` with collation `utf8mb4_unicode_ci`.
4. **Import the tables and demo data.** Select `cst8319`, go to *Import*, import `database/schema.sql`, then import `database/demo-fixtures.sql`.
   Without phpMyAdmin, run this from the project folder:
   ```
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS cst8319 COLLATE utf8mb4_unicode_ci"
   C:\xampp\mysql\bin\mysql.exe -u root cst8319 < database\schema.sql
   C:\xampp\mysql\bin\mysql.exe -u root cst8319 < database\demo-fixtures.sql
   ```
   (In PowerShell, use `cmd /c "..."` around each line because `<` doesn't work there.)
   Only do this on a LOCAL database. schema.sql drops and recreates the tables.
5. **Set up your local config.** Copy `config/database.example.php` to `config/database.local.php`. The example already has the XAMPP defaults (user `root`, no password, port 3306). Change them only if your MySQL is different.
6. **Check the connection** (optional): `C:\xampp\php\php.exe scripts\test_database.php`
7. **Start the site** from the project folder:
   `C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public`
   then open http://127.0.0.1:8080
8. **Log in** with a demo account. The password for all three is `LocalDemoOnly-2026!`

   | Email | Role |
   |---|---|
   | user@example.test | regular user |
   | sam@example.test | regular user (use this one to show a booking conflict) |
   | admin@example.test | administrator |

The demo data has 8 resources in 5 categories. "Mini projector" is under maintenance (so it can't be booked) and "Old camcorder" is inactive (hidden from the catalogue). None of them have photos yet, so upload one from *Manage Resources* to see it on the catalogue.

**Already had the Demo 3 database?** You don't need to start over. Run `database/migrations/2026-12-03-maintenance-index.sql` once to add the new index.

## Things to try

1. Log in as `user@example.test`, open *Demo projector*, book tomorrow 10:00–11:00.
2. Log in as `sam@example.test` in a private window and try 10:30–11:30 on the same item. It's refused. 11:00–12:00 works.
3. As the user, cancel the booking on *My Reservations*, then change your name and password on *My Profile*.
4. Log in as `admin@example.test`. Start maintenance on a resource that has no upcoming bookings and see that it can't be booked. Complete it again.
5. On *Manage Resources*, edit a resource and upload a photo. It shows on the catalogue and the details page.

## Running the tests

**Unit tests** (no database needed, takes a second):
```
C:\xampp\php\php.exe tests\test_models.php
```
Expected: `43 passed, 0 failed`.

**Integration tests** (need Python 3.10+ and XAMPP in `C:\xampp`; you do NOT need to start Apache or MySQL):
```
py -3 tests\integration_tests.py
```
It starts its own temporary database and two temporary PHP servers, so it never touches your local data or the live site. It logs in as test users and checks bookings, overlaps, two people booking at once, cancelling, the 403 on admin pages, every admin page, profile editing, password changes, photo uploads, paging and the skip links. Expected: 55 lines starting with `PASS` and no error at the end. If XAMPP is somewhere else, set `$env:XAMPP_ROOT="D:\xampp"` first.

**Index check:** run `database/explain-check.sql` in phpMyAdmin (SQL tab) on your local database. Each query should show an index name in the `key` column. The comments in the file say what to expect.

## Putting it on a web host

1. Upload `public/`, `src/` and `config/database.php` keeping the same folders. Set the site's web root to the `public` folder so `src/` and `config/` are not reachable from the browser.
2. Create the database on the host and import `database/schema.sql`. Use `demo-fixtures.sql` only if you want the demo accounts there (change their passwords after).
3. Create `config/database.local.php` on the server with the host's database details. Never upload it to GitHub.
4. Make sure the web server can write to `public/uploads/resources/` (permissions 755).
5. Open the site, log in as an admin and check one booking, one cancel and one photo upload.

## How we make changes (Git)

1. `git switch main` then `git pull`
2. Make a branch: `git switch -c feature/short-name`
3. Make your change and run both test commands above
4. Commit with a message that says what changed, e.g. `Add MaintenanceService for starting and finishing repairs`
5. `git push -u origin feature/short-name` and open a pull request on GitHub
6. A different teammate reviews and approves it (main needs one approval), then it's merged with a merge commit (not squash) so every commit keeps its author

After a merge, run both tests on the merged `main`, and everyone pulls and checks one booking and one cancel on their own XAMPP. If a merge breaks something, open that pull request on GitHub and click *Revert*. Never commit `config/database.local.php`, and never run `schema.sql` or `demo-fixtures.sql` on the live database.

## Troubleshooting

- **"Database configuration file not found"**: you skipped step 5. Copy `database.example.php` to `database.local.php`.
- **"Unable to connect to the ResourceHub database"**: MySQL isn't running, or the port/password in `database.local.php` is wrong.
- **Port 8080 already in use**: use another port, e.g. `-S 127.0.0.1:8081`.
- **Photo upload says it's too big**: photos must be 2 MB or less. If PHP refuses smaller files, check `upload_max_filesize` in `C:\xampp\php\php.ini`.

## Team

| Member | Role |
|---|---|
| Thian Zanniat Laizo | Project lead, deployment |
| Jasper Godse | Database |
| Nicholas Yu | Backend (booking and maintenance logic) |
| Jonathan Rock | Frontend and accessibility |
| Hassan Abou-Abbas | Documentation, models, testing |
