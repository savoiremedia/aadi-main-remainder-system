# Run Locally — Reminder System

## Every Time You Want to Start the Project

```bash
sudo mkdir -p /var/www/html/aadi
sudo cp -r "/home/nitesh/Desktop/Projects/Reminder System" /var/www/html/aadi/reminder
sudo chown -R www-data:www-data /var/www/html/aadi/reminder
sudo chmod -R 755 /var/www/html/aadi/reminder
sudo service apache2 start
```

Then open: http://localhost/aadi/reminder/

**Login:** `admin` / `admin123`

---

## First Time Only (One-time Setup)

```bash
sudo apt install libapache2-mod-php -y
sudo service apache2 restart
```

---

## Useful Commands

| Task | Command |
|------|---------|
| Start Apache | `sudo service apache2 start` |
| Stop Apache | `sudo service apache2 stop` |
| Restart Apache | `sudo service apache2 restart` |
| Check Apache status | `sudo service apache2 status` |
