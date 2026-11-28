# ResourceHub

ResourceHub is a web app for booking shared equipment and rooms (projectors, laptops, cameras, meeting rooms). Users browse the catalogue and reserve a time slot, and the server refuses any booking that overlaps another active booking for the same item. Administrators manage users, categories, resources, maintenance and reservations.

CST8319 Software Development Project, Group 1 (Algonquin College).

Built with PHP 8, MySQL/MariaDB (through PDO), Bootstrap 5 and plain JavaScript. It runs locally on XAMPP. DreamHost removed phpMyAdmin in November 2026, so for now we develop and demo on localhost.

## What works right now (Demo 3)

User side:
- Log in and log out (accounts are created by an admin, there is no sign-up page)
- Home page with categories and featured resources
- Browse the catalogue with search, category filter and status filter
- Resource details page with "Check Availability" and "Reserve Now"
- The conflict check: overlapping bookings are rejected, back-to-back bookings are allowed
- My Reservations: upcoming, in progress, completed and cancelled bookings, and cancelling an upcoming booking
- Profile page with booking totals

Admin side (working, but these pages still have their SQL inside the page; they move to the new structure in Part 4):
- Dashboard, manage users, categories, resources, maintenance and reservations
- Admin pages return 403 for visitors and regular users

## Folder structure

```
config/          database connection (database.php) and a template for your local settings
database/        schema.sql (tables), demo-fixtures.sql (local demo data), query.sql (useful queries),
                 data.sql (older sample data from Demo 2)
public/          the website itself. Point the web server here.
  includes/      session + CSRF helpers (auth.php), navbar and footer
  admin/         admin pages and the admin access check (_auth.php)
src/             the PHP classes the pages use
  Models/        User, Category, Resource, Reservation, MaintenanceNote
  Repositories/  all SQL for users, categories, resources and reservations
  Services/      AuthService (login/logout/admin check), ReservationService (booking rules)
  bootstrap.php  loads the classes automatically
scripts/         test_database.php (checks your database connection)
tests/           test_models.php (unit tests), demo3.py (full booking tests)
```

How a request flows: a page in `public/` handles the form, calls a service in `src/Services/`, the service uses a repository in `src/Repositories/` for the SQL, and the repository returns model objects from `src/Models/`. Only repositories talk to the database.

## Run it on your own computer (XAMPP)

You need XAMPP with PHP 8.1 or newer.

1. **Get the code.** Clone the repo (or extract the ZIP) into a folder that is NOT inside `htdocs`, for example `Documents\ResourceHub`.
2. **Start MySQL** in the XAMPP Control Panel.
3. **Create the database.** Open http://localhost/phpmyadmin, click *New*, create a database called `cst8319` (collation `utf8mb4_unicode_ci`).
4. **Import the tables and demo data.** Select `cst8319`, go to *Import*, import `database/schema.sql`. Then import `database/demo-fixtures.sql`.
   Only do this on your LOCAL database. schema.sql drops and recreates the tables.
5. **Set up your local config.** Copy `config/database.example.php` to `config/database.local.php` and set it to your local MySQL:
   ```php
   return [
       'host' => '127.0.0.1',
       'port' => 3306,
       'database' => 'cst8319',
       'username' => 'root',
       'password' => '',          // XAMPP default is an empty password
       'charset' => 'utf8mb4',
   ];
   ```
   `database.local.php` is in `.gitignore`. Never commit it.
6. **Check the connection** (optional): from the project folder run
   `C:\xampp\php\php.exe scripts\test_database.php`
7. **Start the site:** from the project folder run
   `C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public`
   and open http://127.0.0.1:8080
8. **Log in** with one of the demo accounts (password for all three: `LocalDemoOnly-2026!`):

   | Email | Role |
   |---|---|
   | user@example.test | regular user |
   | sam@example.test | regular user (use this one to show a booking conflict) |
   | admin@example.test | administrator |

The demo data has 8 resources in 5 categories. "Mini projector" is under maintenance (so it can't be booked) and "Old camcorder" is inactive (hidden from the catalogue).

## Running the tests

**Model unit tests** (no database needed, takes a second):
```
C:\xampp\php\php.exe tests\test_models.php
```
Expected: `26 passed, 0 failed`.

**Full booking tests** (needs Python 3.10+ and XAMPP installed in `C:\xampp`; you do NOT need to start Apache or MySQL):
```
py -3 tests\demo3.py
```
It starts its own temporary database and two temporary PHP servers, so it never touches your local data or DreamHost. It logs in as test users and checks bookings, overlaps, back-to-back bookings, cancelling, two people booking at the same moment, logout, the 403 on admin pages, and the admin pages. Expected: 38 lines starting with `PASS`, and no error at the end. If XAMPP is somewhere else, set `$env:XAMPP_ROOT="D:\xampp"` first.

## How we make changes (Git)

1. `git switch main` then `git pull`
2. Make a branch: `git switch -c feature/short-name`
3. Make your change, run both test commands above
4. Commit with a message that says what changed, e.g. `Add ReservationService with the conflict check`
5. `git push -u origin feature/short-name` and open a pull request on GitHub
6. A teammate reviews and approves it (main needs one approval), then Thian merges it with a merge commit

## Rolling out a change

1. After a pull request is merged, run both test commands on the merged `main`.
2. Everyone runs `git switch main` and `git pull`, then checks one booking and one cancel on their own XAMPP setup.
3. If a merge breaks something, open that pull request on GitHub and click *Revert*, which makes a new pull request that undoes it.
4. Never commit `config/database.local.php`, and never run `schema.sql` or `demo-fixtures.sql` on the DreamHost database.

## Team

| Member | Role |
|---|---|
| Thian Zanniat Laizo | Project lead, deployment |
| Jasper Godse | Database |
| Nicholas Yu | Backend (booking logic) |
| Jonathan Rock | Frontend |
| Hassan Abou-Abbas | Documentation, models, testing |
