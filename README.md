<h1 align="center">🛍️ WhatsApp Fashion Store</h1>

<p align="center">
  <b>Fashion showcase website with WhatsApp ordering and a full back-office ("Espace pro")</b><br>
  Catalogue · Colours & sizes · Promotions · Cart → WhatsApp · Orders & customers · Installable app (PWA)
</p>

<p align="center">
  <img src="https://img.shields.io/badge/PHP-8+-777BB4?style=flat-square&logo=php&logoColor=white" />
  <img src="https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=flat-square&logo=mysql&logoColor=white" />
  <img src="https://img.shields.io/badge/Bootstrap-5-7952B3?style=flat-square&logo=bootstrap&logoColor=white" />
  <img src="https://img.shields.io/badge/WhatsApp-Ordering-25D366?style=flat-square&logo=whatsapp&logoColor=white" />
  <img src="https://img.shields.io/badge/PWA-Installable-5A0FC8?style=flat-square&logo=pwa&logoColor=white" />
  <img src="https://img.shields.io/badge/Version-3.1-c4a052?style=flat-square" />
</p>

<p align="center">
  <img src="screenshots/home.png" alt="Home page" width="90%">
</p>

---

## 📌 Overview

Many shops in Africa sell mainly through **WhatsApp**. This project gives them a professional online catalogue without the cost and complexity of a full e-commerce site. Customers browse, fill a cart **without creating an account**, and send their order to the shop's WhatsApp in one tap, as a ready-made message with items, colours, sizes, quantities and the total.

The shop owner runs everything from a private **back-office** (*Espace pro*): products, categories, promotions, banners, delivery fees, orders, customers and staff accounts. No technical skills are needed.

The design takes its cue from large fashion retailers, with a two-level mega menu, colour swatches and a mobile-first layout. It works on any **cPanel shared hosting** with PHP and MySQL.

> This repository is a **demo version** with a fictitious brand ("Maison Élégance"). It contains no real shop data.

---

## ✨ Key Features

### 🛒 Storefront
- **Two-level menu** (e.g. *Women → Dresses*) that the owner edits from the back-office
- Product pages with a **photo gallery per colour**, sizes, stock status and a size guide
- **"New" badges** with an adjustable duration, plus **sales** with start and end dates
- Banners with an optional **flash-sale countdown**
- **Favourites**, instant search and filters (category, colour, size, price, promotions)
- A **cart without a customer account** that sends the order to WhatsApp, with delivery fee by zone (city delivery or shipping to other cities)
- A **"Notify me when back in stock"** button for sold-out items
- Store locations with **map, opening hours and directions**
- Editable pages (*About*, *How to order*, *Delivery & payment*)
- **Installable app (PWA)**: home-screen icon, offline page and cache
- SEO: clean meta tags, `sitemap.xml` and `robots.txt`

### 🧑‍💼 Back-office (Espace pro)
- A **dashboard** showing products online, new items, sales, stock-outs, orders to process, monthly revenue, best sellers and most viewed items
- **Products**: colours, sizes, stock per colour/size, multiple photos (automatically resized to WebP), drafts or published
- **Order requests**: every WhatsApp order is saved, with statuses (*new → confirmed → paid → delivered*)
- **Customer file**: segments (new, loyal, inactive), total spent and an **Excel export**
- **Delivery zones & payment methods**
- **Banners, pages, site menu, colours and popular searches**
- **Staff accounts with limited rights** (owner = super admin)
- An **activity log** and a **recycle bin** (emptied automatically after 30 days)
- **Backups & restore**, with an optional **monthly backup sent by email**
- Password reset by email and login throttling

### ⚙️ Technical
- A **web installer** (`install.php`) that creates the database, writes the config and then locks itself
- **Automatic database migrations** when you update the files
- Uploads are protected, and images are processed with GD (resizing and WebP thumbnails)
- CSRF protection, hashed passwords, a secured session and a maintenance mode

---

## 🖼️ Screenshots

| Product listing | Product page |
|---|---|
| <img src="screenshots/catalogue.png" width="100%"> | <img src="screenshots/product.png" width="100%"> |

| Back-office dashboard | Mobile |
|---|---|
| <img src="screenshots/admin.png" width="100%"> | <img src="screenshots/mobile.png" width="60%"> |

---

## 🚀 Installation

### Local (XAMPP – Windows)
1. Clone the repository into `C:\xampp\htdocs\`:
   ```bash
   cd C:\xampp\htdocs
   git clone https://github.com/Junior-DJOUAKEP/whatsapp-fashion-store.git
   ```
2. Start **Apache** and **MySQL** in XAMPP.
3. Open **http://localhost/whatsapp-fashion-store/install.php** in a browser. Don't double-click the file.
4. Database: `localhost` / `3306` / a name of your choice / `root` / empty password, and tick **"Créer la base"**.
5. Create the owner account, then log in at **`/espace-pro/`**.

### Shared hosting (cPanel)
1. Create a MySQL database and user in cPanel.
2. Upload the files to `public_html/` (or a subfolder).
3. Open `https://your-domain.com/install.php` and follow the steps.
4. *(Optional)* Add a daily cron job: `php /home/USER/public_html/cron/quotidien.php`

### First steps after installation
**Paramètres** (shop name, logos, WhatsApp number) → **Catégories** → **Articles** → **Livraison et paiement** → **Bannières**

---

## 🎨 Customisation

| What | Where |
|---|---|
| Shop name, logos, WhatsApp number, social links | *Espace pro → Paramètres* |
| Colours, fonts, layout | `assets/css/site.css` |
| Texts and pages | *Espace pro → Pages / À propos* |
| Menu | *Espace pro → Menu du site* |

---

## 🧱 Tech Stack

| Layer | Technology |
|---|---|
| Backend | PHP 8 (PDO, strict types) |
| Database | MySQL / MariaDB |
| Frontend | Bootstrap 5, custom CSS, vanilla JavaScript |
| Images | GD (resizing, WebP) |
| App | PWA (manifest + service worker) |

```
whatsapp-fashion-store/
├── espace-pro/     # back-office (products, orders, customers, settings...)
├── includes/       # config, DB, auth, catalogue logic, backups, front templates
├── database/       # schema.sql + migrations (applied automatically)
├── assets/         # CSS, JS, images
├── uploads/        # product photos, banners, logos (protected)
├── cron/           # daily tasks
├── install.php     # web installer (locks itself after use)
└── *.php           # public pages (home, catalogue, product, cart...)
```

---

## 👨‍💻 Author

**Ing. Junior DJOUAKEP DIEKEP** · Computer Engineer & Web Developer, Douala, Cameroon

[![GitHub](https://img.shields.io/badge/GitHub-Junior--DJOUAKEP-181717?style=flat-square&logo=github)](https://github.com/Junior-DJOUAKEP)
[![LinkedIn](https://img.shields.io/badge/LinkedIn-Junior%20DJOUAKEP-0A66C2?style=flat-square&logo=linkedin)](https://www.linkedin.com/in/junior-djouakep-diekep-6233591b2)
[![WhatsApp](https://img.shields.io/badge/WhatsApp-+237%20680%2003%2024%2038-25D366?style=flat-square&logo=whatsapp&logoColor=white)](https://wa.me/237680032438)

💼 *Want a WhatsApp store for your business? Get in touch.*

---

© 2026 Junior DJOUAKEP DIEKEP. All rights reserved. This code is published as a portfolio demonstration.
