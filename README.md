# ICNHAEM-2027 Official Conference Website (Hostinger Ready)

**Preview:** https://icnhaem-2027.onrender.com/

Official website for **ICNHAEM-2027** — *International Conference on Nanomaterials, Hydrogen and Advanced Energy Materials and Devices* (**18–20 March 2027**, Banaras Hindu University, Varanasi, India).

## Folder Structure

- `/` — Frontend HTML pages (`index.html`, `about.html`, `abstract.html`, `registration.html`, `contact.html`, `portal.html`) & `.htaccess`
- `/api/` — PHP backend endpoints (`config.php`, `schema.sql`, `abstract.php`, `registration.php`, `auth.php`, `admin.php`)
- `/assets/` — Static assets (`css/style.css`, `js/`, `images/`, `files/abstract-template.docx`)
- `/uploads/` — Protected server storage for submitted abstracts, payment proofs, and student IDs

## Quick Hostinger Setup

1. Extract this ZIP directly into `public_html`.
2. Copy your 4 extra BHU campus photos (`bhu-main-gate.jpg`, `bhu-historic.jpg`, `bhu-library.jpg`, `bhu-gate-night.jpg`) into `assets/images/`.
3. Create a MySQL database & user in Hostinger hPanel -> Databases -> Management.
4. Open phpMyAdmin and import `api/schema.sql`.
5. Edit `api/config.php` with your real Hostinger MySQL credentials and a strong `ADMIN_PASS`.
6. Access the Admin Panel at `https://icnhaem2027.com/api/admin.php`.
