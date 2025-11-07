# ASAA Healthcare

This repository contains the ASAA Healthcare PHP application used for managing appointments, staff, patients and payments.

Short notes
- PHP application intended to run on XAMPP or similar LAMP/WAMP stack.
- Database connection details are in `config/` and should never be committed.

Quick local run
1. Install and start XAMPP (Apache + MySQL).
2. Put this project in your web root (already located at `C:\xampp\htdocs\asaa_healthcare`).
3. Create a database and import the provided backup SQL if needed (see `backups/`).
4. Update `config/config.php` (or `config/database.php`) with DB credentials.
5. Visit http://localhost/asaa_healthcare in your browser.

What I added
- `README.md` — this file.
- `.gitignore` — configured to ignore sensitive files and generated artifacts.

Next steps
- Let me know the desired GitHub repository name and visibility (public/private). I can create the remote and push if you want and if you provide credentials or allow me to use the GitHub CLI.
