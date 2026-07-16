# LAN Deployment Guide for PHP Inventory Management System (XAMPP)

This guide walks you through setting up and deploying the Inventory Management System on a Local Area Network (LAN) using XAMPP on Windows.

---

## 1. Prerequisites & Environment Details
* **Server Operating System**: Windows (10/11 or Server)
* **Server IP Address**: `192.168.123.43`
* **XAMPP Installation Path**: `C:\xampp`
* **Project Location**: `C:\xampp\htdocs\inventory`
* **Access URL**:
  * **From Server**: `http://localhost/inventory` or `http://192.168.123.43/inventory`
  * **From LAN Clients**: `http://192.168.123.43/inventory`

---

## 2. Centralized Configuration
The project uses a centralized configuration file located at:
`[config/app.php](file:///C:/xampp/htdocs/inventory/config/app.php)`

To change the server IP address or project folder name in the future, simply update these constants:
```php
define('SERVER_IP', '192.168.123.43');
define('PROJECT_NAME', 'inventory');
```
*Note: The system automatically detects whether users connect via localhost or the LAN IP and adjusts base paths dynamically without requiring code modifications.*

---

## 3. Step-by-Step Server Setup

### Step A: XAMPP Control Panel Startup
1. Click the Windows Start menu and search for **XAMPP Control Panel**.
2. Right-click and choose **Run as administrator** (required for registering services and bypassing local port locks).
3. In the XAMPP Control Panel, locate the **Apache** and **MySQL** rows.
4. Click **Start** for both modules. Ensure their status lights turn green.

### Step B: Enable Apache LAN Access
By default, XAMPP's Apache configuration is set to allow local and network connections. Verify this in the configuration file:
1. Open `C:\xampp\apache\conf\httpd.conf` in a text editor.
2. Search for the `Listen` directive. It should read:
   ```apache
   Listen 80
   ```
   *(Ensure it does not restrict to `Listen 127.0.0.1:80`).*
3. Search for the directory access control block for `htdocs`. It should have the following settings:
   ```apache
   <Directory "C:/xampp/htdocs">
       Options Indexes FollowSymLinks Includes ExecCGI
       AllowOverride All
       Require all granted
   </Directory>
   ```
4. If you made any edits, click **Restart** on Apache in the XAMPP Control Panel.

### Step C: Configure PHP settings (php.ini)
To support multi-user LAN workloads and file/Excel parsing:
1. In XAMPP Control Panel, click the **Config** button next to Apache and select **PHP (php.ini)**.
2. Ensure the following values are configured to support larger spreadsheet imports:
   ```ini
   max_execution_time = 300
   memory_limit = 256M
   post_max_size = 50M
   upload_max_filesize = 50M
   ```
3. Secure PHP sessions by setting:
   ```ini
   session.cookie_httponly = 1
   ```
4. Save the file and **Restart** Apache.

### Step D: Windows Firewall Configuration
To allow other computers on the LAN to access Apache, you must open ports `80` (HTTP) and `443` (HTTPS) on the server's Windows Defender Firewall.

#### Option 1: Using PowerShell (Fastest)
Open PowerShell as **Administrator** and run:
```powershell
# Open Port 80 for HTTP LAN traffic
New-NetFirewallRule -DisplayName "Apache HTTP Server (Port 80)" -Direction Inbound -LocalPort 80 -Protocol TCP -Action Allow

# Open Port 443 for HTTPS LAN traffic (if SSL is enabled)
New-NetFirewallRule -DisplayName "Apache HTTPS Server (Port 443)" -Direction Inbound -LocalPort 443 -Protocol TCP -Action Allow
```

#### Option 2: Using GUI
1. Open **Windows Defender Firewall with Advanced Security** (search in Start menu).
2. Click on **Inbound Rules** in the left sidebar.
3. Click **New Rule...** in the right sidebar.
4. Select **Port** and click **Next**.
5. Choose **TCP** and specify **Specific local ports**: `80, 443`, then click **Next**.
6. Select **Allow the connection** and click **Next**.
7. Check **Domain**, **Private**, and **Public** networks, then click **Next**.
8. Name the rule `Apache HTTP/HTTPS Servers` and click **Finish**.

---

## 4. Client Connection
1. Ensure the client computer is connected to the same LAN / Wi-Fi router as the server.
2. Open a web browser (Chrome, Edge, Firefox).
3. Navigate to: `http://192.168.123.43/inventory`
4. The system is now fully accessible.

---

## 5. Troubleshooting
* **"Connection Timed Out" on Client**:
  * Verify the server's local firewall is turned off or Apache HTTP server port rules are active.
  * Ensure the server and client are on the same subnet (e.g., both have IPs starting with `192.168.123.x`).
* **Database Connection Errors**:
  * MySQL must only run on the server PC. Client machines do not need MySQL or XAMPP installed.
  * In `[config.php](file:///C:/xampp/htdocs/inventory/config.php)`, ensure the database connection host is set to local loopback `127.0.0.1` because the PHP interpreter runs on the server local machine.
* **Uploaded Files Location**:
  * Batch upload spreadsheets parse directly inside the browser using client-side JavaScript. No physical files are saved on the client PCs, and database transactions write directly to the server's database.
