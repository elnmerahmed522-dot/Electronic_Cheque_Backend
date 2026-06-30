# 🛡️ FortressPay Backend API (Laravel 11)

This is the API server for the **Electronic Cheque System (FortressPay)**, built with **Laravel 11** in **Strict API mode**. It handles cryptographic signatures (RSA), manages bank account balances, triggers OTP verification emails, and maintains immutable audit logs.

> [!NOTE]
> This repository contains the **Backend API** code. To run the full application, you will also need the [Frontend SPA Repository].

---

## 🏗️ System Architecture

```mermaid
graph TD
    subgraph Frontend [React SPA (Port 3000)]
        UI[User Interface]
        AX[Axios Client with Sanctum]
        QR[QR Code Rendering]
        AR["i18n (AR / EN)"]
    end

    subgraph Backend [Laravel 11 API (Port 8000)]
        AC[Auth & Sanctum Middleware]
        CQ[Cheque Service]
        RSA[RSA Cryptographic Engine]
        OTP[OTP Verification Service]
        AUD[Audit Logger]
    end

    subgraph Database [MySQL]
        U[(Users Table)]
        BA[(Bank Accounts)]
        EC[(Electronic Cheques)]
        OV[(OTP Verifications)]
        AL[(Audit Logs)]
    end

    UI --> AX
    AX -- Sanctum API Calls --> AC
    AC --> CQ
    CQ --> RSA
    CQ --> OTP
    CQ --> AUD
    
    CQ --> EC
    OTP --> OV
    AUD --> AL
    BA --> U
```

---

## 🔒 Core Security Workflows

### 1. Issuing a Cheque (2-Step Verification)
To prevent unauthorized transactions, cheque issuance requires a strict double-handshake verification process:
* **Step 1 (Draft Stage):** The Customer requests to issue a cheque (`POST /api/cheques`). The system validates the account balance, creates the record with a `pending` status, and triggers the `OtpService` to send a secure verification code to the customer.
* **Step 2 (Confirmation Stage):** The Customer submits the OTP (`POST /api/cheques/confirm`). Upon successful verification, the system uses server-side **RSA Private Keys** to generate a cryptographic signature of the cheque details, updates the cheque status to `sent`, and logs the operation.

### 2. External Payee / Guest Claim Portal
Cheques can be sent to non-registered payees using only their Email and a 4-Digit Security PIN:
* The recipient receives a secure link via email: `/claim-cheque/{token}`.
* To view or claim the cheque, the recipient must input the correct 4-digit PIN.
* **Anti-Brute Force:** 3 failed PIN attempts permanently locks the cheque (`status = locked`).
* **Expiry:** The claim token expires automatically after 7 days (`status = expired`).
* **Dynamic QR Code:** Upon successful PIN validation, a time-limited (5-minute) dynamic QR code starting with `DYN-...` is generated and cached, which the payee presents to a Bank Teller.

### 3. Bank Teller Scanner Workflow
* The Teller scans the payee's dynamic QR code.
* The system validates the signature and ensures the cheque is `sent` or `verified` and has not expired or been cashed (`POST /api/scanner/validate`).
* The Teller approves the transaction (`POST /api/scanner/{id}/cash`). The system transfers funds, updates the status to `cashed`, and logs the action in the audit ledger.

---

## 👥 Roles & Permission Matrix

| Role | Permissions |
| :--- | :--- |
| **Customer** | Issue cheques (2-step), view personal ledger, cancel pending cheques, update profile settings. |
| **Receiver** | View received cheques, verify details, generate dynamic QR codes to cash cheques. |
| **Bank Teller** | Scan dynamic QR codes, validate cryptographic signatures, mark cheques as `cashed` / cleared. |
| **Bank Admin** | Full system oversight, audit logs tracking, settings management (OTP expiry, auto-approval thresholds). |

---

## 📂 Backend Project Structure

```
Back_end/
├── app/
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── Api/
│   │   │       ├── Admin/               # Admin controls & settings
│   │   │       ├── Auth/                # Sanctum Login/Register
│   │   │       ├── Customer/            # Cheque creation & Ledger
│   │   │       ├── Teller/              # Scanner verification & Cashing
│   │   │       ├── ProfileController.php# User profiles & avatar uploads
│   │   │       └── GuestChequeApiController.php  # External payee claim endpoints
│   │   └── Middleware/
│   ├── Models/
│   │   ├── User.php                     # Supports SoftDeletes, roles
│   │   ├── BankAccount.php              # Encrypted account numbers
│   │   ├── ElectronicCheque.php         # Holds signatures, status, dates
│   │   ├── OtpVerification.php          # Track failed OTP attempts
│   │   └── AuditLog.php                 # Immutable event tracking
│   └── Services/
│       ├── ChequeService.php            # Core business logic (Debit/Credit)
│       ├── OtpService.php               # OTP generation, delivery, & rate limits
│       └── RsaEncryptionService.php     # OpenSSL Private/Public key engine
├── config/
├── database/
│   ├── migrations/                      # System schemas, triggers, check constraints
│   └── seeders/                         # Setup roles & demo users
└── routes/
    └── api.php                          # Protected & Guest routes
```

---

## 📡 Key API Endpoints

### 🔐 Authentication & Session
* `POST /api/login` - Authenticate user, return role & Sanctum cookie.
* `POST /api/logout` - Clear cookies & invalidate sessions.
* `GET /api/user` - Fetch authenticated user details & bank balances.

### 💳 Electronic Cheques
* `GET /api/cheques` - View cheque ledger (Sent / Received).
* `POST /api/cheques` - Draft a new cheque & trigger OTP validation (Step 1).
* `POST /api/cheques/confirm` - Confirm OTP and apply RSA signature (Step 2).
* `POST /api/cheques/{id}/cancel` - Cancel a cheque before it is claimed or cashed.

### 🧑‍💼 Profile & Settings
* `POST /api/profile/update` - Update name, phone, and upload avatar (`multipart/form-data`).

### 🔍 External Payee Portal (Public/Guest)
* `GET /api/guest/cheques/claim-details` - Retrieve public metadata of the cheque using token.
* `POST /api/guest/cheques/verify-pin` - Authenticate guest access with a 4-Digit Security PIN (3 attempts limit).

---

## 🛠️ Installation & Setup

1. **Clone the Repository**
2. **Install dependencies:**
   ```bash
   composer install
   ```
3. **Copy environment configuration:**
   ```bash
   copy .env.example .env
   ```
4. **Generate the App Key:**
   ```bash
   php artisan key:generate
   ```
5. **Database Configuration:** Configure your database credentials in `.env` (create a database named `electronic_check` in MySQL).
6. **Run migrations and seed data:**
   ```bash
   php artisan migrate --seed
   ```
7. **Expose Storage files:** Ensure the storage link exists so uploaded profiles and QR codes are web-accessible:
   ```bash
   php artisan storage:link
   ```
8. **Start the API server:**
   ```bash
   php artisan serve --host=192.168.1.7 --port=8000
   ```
   *(Note: Run `node update-ip.js` in the project root to automatically sync active network IP addresses).*
9. **Start the Queue Worker:** Required for asynchronous OTP and cheque emails:
   ```bash
   php artisan queue:work --tries=3 --timeout=30
   ```
