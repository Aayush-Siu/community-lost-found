# Community Lost & Found Platform

A web application that helps people report lost belongings, report found items, search for them, and claim found items through a secure, admin-verified process.

College web development project by **Aayush Poudel**, **Gomendra Multiple College**.

## Features

**For users**
- Register with email verification (6-digit code sent by email)
- Log in and log out, with secure password storage
- Report lost items (photo optional) and found items (photo required)
- Search items by name, description or location, and filter by category
- Claim a found item by describing proof of ownership
- View and manage your own reports and claims
- Forgot password / change password with a one-time email link (valid for 1 hour)

**For administrators**
- Dashboard with statistics
- Review ownership claims next to the finder's private verification details
- Approve or reject claims (approval marks the item as returned)
- Hide or restore inappropriate reports

**Spam and safety measures**
- Maximum 5 reports per user per day
- Duplicate pending claims are blocked
- Finder's private details are visible only to admins
- Email verification before an account is created
- Passwords and reset tokens are stored hashed
- Prepared SQL statements and CSRF tokens on important actions
- Upload checks: JPG, PNG or WEBP only, up to 3 MB

## Technologies

PHP, MySQL, HTML, CSS, JavaScript, XAMPP, phpMyAdmin, Brevo (email API)

## How to run it on your computer

1. Install [XAMPP](https://www.apachefriends.org/) and start **Apache** and **MySQL**.
2. Copy this project folder into `C:\xampp\htdocs\` (for example `C:\xampp\htdocs\community-lost-found`).
3. Open `http://localhost/phpmyadmin`, click **Import**, and import `database/schema.sql`. This creates the database `community_lost_found` with all tables.
4. Copy `config/mail.example.php` and name the copy `config/mail.php`. Open it and add:
   - your Brevo API key
   - your verified Brevo sender email
5. Open the site at `http://localhost/community-lost-found/`.

`config/db.php` uses the XAMPP defaults: host `localhost`, user `root`, empty password.

## Creating an administrator

1. Register a normal account on the site.
2. In phpMyAdmin, open the `community_lost_found` database, click the **SQL** tab, and run:

```sql
UPDATE users SET role = 'admin' WHERE email = 'your-email@gmail.com';
```

3. Log in again. You will see the **Admin Dashboard** button.

## Project structure

```
config/       Database, login checks and email settings
css/          Stylesheet
database/     schema.sql (empty table structure)
images/       Logo
uploads/      Photos uploaded by users (not stored on GitHub)
*.php         Pages of the website
```

## Known limits

- Emails are sent with Brevo's free plan (300 per day). Messages may land in the Spam folder because the sender is a free Gmail address.
- Reports go live immediately and the admin hides suspicious ones afterwards (post-moderation), so urgent reports are not delayed.

## Author

**Aayush Poudel**