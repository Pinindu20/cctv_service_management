# Technical Architecture — CCTV & Network Service Management System

## 1. Existing Project Analysis (Baseline Audit)

An inspection of the existing workspace (`cctv_service_management`) establishes the following verified baseline:

| Dimension | Current State |
| :--- | :--- |
| **PHP Version** | `PHP 8.2.12` (CLI, `composer.json` constraint: `^8.2`) |
| **Laravel Version** | `Laravel Framework 12.74.0` (`^12.0` in `composer.json`) |
| **Installed Composer Packages (`require`)** | `laravel/framework` (`^12.0`), `laravel/sanctum` (`^4.0`), `laravel/tinker` (`^2.10.1`) |
| **Installed Composer Packages (`require-dev`)** | `fakerphp/faker` (`^1.23`), `laravel/pail` (`^1.2.2`), `laravel/pint` (`^1.24`), `laravel/sail` (`^1.41`), `mockery/mockery` (`^1.6`), `nunomaduro/collision` (`^8.6`), `phpunit/phpunit` (`^11.5.50`) |
| **Database Configuration** | Configured in `.env` for **MySQL** (`127.0.0.1:3306`, database `cctv_service_db`, `utf8mb4` / `utf8mb4_unicode_ci`). `config/database.php` defaults to `sqlite` when `DB_CONNECTION` is unset. Four baseline migrations have already run (`users`/`password_reset_tokens`/`sessions`, `cache`, `jobs`, `personal_access_tokens`). |
| **Session, Cache & Queue Drivers** | `.env` sets `SESSION_DRIVER=database`, `CACHE_STORE=database`, `QUEUE_CONNECTION=database`, `BROADCAST_CONNECTION=log`, `FILESYSTEM_DISK=local`, `MAIL_MAILER=log`. |
| **API Setup** | `bootstrap/app.php` wires `routes/api.php` (auto-prefixed `/api`) and `health: '/up'`. `routes/api.php` currently exposes only `GET /api/user` guarded by `auth:sanctum`. No API versioning, exception normalization, or custom rate limiters exist yet. |
| **Authentication Setup** | `config/auth.php` defines only the default `web` session guard and `users` Eloquent provider (`App\Models\User`). Sanctum `^4.0` is installed with `personal_access_tokens` migrated and `config/sanctum.php` published (`guard => ['web']`, `expiration => null`), **but `App\Models\User` does not yet include `HasApiTokens`**, and no role/status columns or login endpoints exist. |
| **Frontend Dependencies** | `package.json` includes `vite` (`^7.0.7`), `laravel-vite-plugin` (`^2.0.0`), `tailwindcss` (`^4.0.0`), `@tailwindcss/vite` (`^4.0.0`), `axios` (`^1.11.0`), and `concurrently` (`^9.0.1`). `resources/css/app.css` uses Tailwind CSS v4 (`@import 'tailwindcss';`). Pre-built assets exist in `public/build/`. No SPA framework, Alpine.js, Livewire, or starter-kit views are installed. |
| **Directory Structure** | Standard Laravel 12 skeleton (`app/Http/Controllers/Controller.php`, `app/Models/User.php`, `app/Providers/AppServiceProvider.php`, `bootstrap/`, `config/`, `database/`, `public/`, `resources/`, `routes/`, `storage/`, `tests/`). |

### Key Architectural Implications from Baseline
1. **Sanctum 4 is already installed**, making it the natural foundation for Flutter Bearer-token authentication alongside Laravel session auth for the Web portal.
2. **MySQL 8+ and Database Queues** are active, allowing immediate queued notifications and background jobs without external infrastructure dependencies during initial deployment, while remaining Redis-compatible later.
3. **Tailwind CSS v4 + Vite + Blade** is already configured, supporting a fast, maintainable server-rendered Web Admin/Operations Console and Customer Web Portal without unnecessary SPA complexity.
4. **No business logic exists yet**, giving us a clean slate to enforce strict modular separation from Day 1.

---

## 2. Project Overview

The **CCTV & Network Service Management System** is a centralized operations platform designed for a CCTV surveillance, structured cabling, and enterprise/SMB network service company.

### Core Business Capabilities
- **Customer & Site Management:** Maintain customer accounts, multiple physical installation sites (offices, warehouses, retail branches), and installed CCTV/network asset records (NVR/DVR, IP cameras, switches, routers, access points, fiber/UTP links).
- **Complaint & Service Ticket Management:** Customers submit service complaints (via Web or Flutter app) or staff log complaints received by phone/walk-in, complete with site reference, issue category, priority, and media evidence.
- **Appointment Scheduling & Dispatch:** Dispatchers/admins schedule on-site technician visits linked to complaints (or standalone preventive maintenance/installation visits), avoiding double-booking and tracking visit progress.
- **Field Technician Mobile Operations (Flutter App):** Technicians view assigned jobs, navigate to customer sites, update appointment status (`en_route`, `checked_in`, `in_progress`, `completed`), upload before/after photos, capture customer sign-off/OTP, and log parts/work notes.
- **Live Technician Location Tracking:** Periodic GPS updates from active technicians allow dispatchers to view real-time technician positions on a dispatch map and assign the nearest available technician.
- **Multi-Channel Notifications:** Automated alerts via in-app database notifications, email, and mobile push notifications (FCM) across complaint and appointment state transitions.

### Single-Company Scope & Future Expansion Readiness
- **Current Scope:** Designed explicitly for **one operating company** — no `tenants`/`companies` tables, no tenant-switching middleware, and no global tenant query scopes that complicate queries prematurely.
- **Expansion Readiness:** Business logic lives in isolated Services, configuration values (SLA thresholds, working hours, company branding) are centralized in `config/service_management.php` / a `settings` table, and domain boundaries (Customer, Site, Technician, Complaint, Appointment) are cleanly normalized so branching/multi-depot or multi-company scoping can be introduced cleanly in the future if required.

---

## 3. System Architecture

The application adopts a **Modular Monolith** built on Laravel 12 with a **Shared Domain & Service Layer** serving both the Web Application (Blade + Vite) and the REST API (Flutter Mobile Clients).

```mermaid
flowchart TB
    subgraph Clients["Client Layer"]
        WEB["Web Browser<br/>(Admin / Dispatcher / Customer Portal)<br/>Blade + Tailwind v4 + Alpine.js"]
        FLUTTER_TECH["Flutter App<br/>(Technician Field Client)"]
        FLUTTER_CUST["Flutter App<br/>(Customer Client)"]
    end

    subgraph Transport["HTTP / Transport Layer (Laravel 12)"]
        WEB_ROUTES["routes/web.php<br/>(Session + CSRF + Role Middleware)"]
        API_ROUTES["routes/api.php (/api/v1)<br/>(Sanctum Bearer + Throttle + Role Middleware)"]
        WEB_CTRL["Web Controllers<br/>(Thin Adapters -> Views / Redirects)"]
        API_CTRL["API Controllers<br/>(Thin Adapters -> JSON Resources)"]
        REQ["Form Requests & Policies<br/>(Validation + Authorization)"]
    end

    subgraph Core["Shared Business Logic Layer"]
        SVC["Domain Services<br/>(ComplaintService, AppointmentService,<br/>LocationService, DispatchService, etc.)"]
        REPO["Targeted Repositories<br/>(Geo/Dispatch & Reporting Queries Only)"]
        ENUM["PHP 8.2 Backed Enums<br/>(Roles, Statuses, Transitions, Priorities)"]
        MODEL["Eloquent Models & Scopes"]
    end

    subgraph Async["Event & Infrastructure Layer"]
        EVT["Domain Events & Listeners"]
        QUEUE["Laravel Queue Workers<br/>(Database -> Redis-ready)"]
        NOTIF["Notifications<br/>(Database, Mail, FCM Push)"]
        STORE["Storage (Private/Public Disks -> S3-ready)"]
        DB[("MySQL 8+ Database<br/>(cctv_service_db)")]
    end

    WEB --> WEB_ROUTES --> WEB_CTRL
    FLUTTER_TECH --> API_ROUTES --> API_CTRL
    FLUTTER_CUST --> API_ROUTES --> API_CTRL

    WEB_CTRL --> REQ
    API_CTRL --> REQ
    WEB_CTRL --> SVC
    API_CTRL --> SVC

    SVC --> ENUM
    SVC --> MODEL
    SVC --> REPO
    REPO --> MODEL
    SVC --> EVT

    MODEL --> DB
    SVC --> STORE
    EVT --> QUEUE --> NOTIF
```

### Core Architectural Principle: Shared Business Logic Layer
Web Controllers and API Controllers **never duplicate business rules, status transition logic, or DB transactions**.
- **Web Controller** validates via `FormRequest`, authorizes via `Policy`, calls `ComplaintService::create(...)`, and returns `redirect()->route(...)->with('success', ...)`.
- **API Controller** validates via the same (or shared base) `FormRequest`, authorizes via the same `Policy`, calls the **exact same** `ComplaintService::create(...)`, and returns `new ComplaintResource($complaint)` with HTTP `201`.

### Modular Laravel Directory Blueprint

```text
app/
├── Enums/                          # PHP 8.2+ backed enums with state-transition helpers
│   ├── UserRole.php                # admin, dispatcher, technician, customer
│   ├── ComplaintStatus.php         # submitted, acknowledged, assigned, in_progress, resolved, closed, cancelled, reopened
│   ├── ComplaintPriority.php       # low, medium, high, critical
│   ├── AppointmentStatus.php       # scheduled, confirmed, en_route, checked_in, in_progress, completed, rescheduled, cancelled, no_show
│   ├── TechnicianDutyStatus.php    # off_duty, available, busy, on_break
│   └── EquipmentCategory.php       # cctv_camera, nvr_dvr, network_switch, router_firewall, cabling, access_control
├── Events/                         # Immutable domain facts
│   ├── ComplaintSubmitted.php
│   ├── ComplaintStatusChanged.php
│   ├── AppointmentScheduled.php
│   ├── AppointmentStatusChanged.php
│   ├── TechnicianAssigned.php
│   └── TechnicianLocationUpdated.php
├── Exceptions/
│   ├── DomainException.php
│   └── InvalidStateTransitionException.php
├── Http/
│   ├── Controllers/
│   │   ├── Web/                    # Admin, Dispatcher, Customer Blade controllers
│   │   │   ├── Auth/
│   │   │   ├── Admin/
│   │   │   ├── Dispatch/
│   │   │   └── Portal/
│   │   └── Api/
│   │       └── V1/                 # Versioned Flutter REST endpoints
│   │           ├── AuthController.php
│   │           ├── ComplaintController.php
│   │           ├── AppointmentController.php
│   │           ├── TechnicianLocationController.php
│   │           ├── CustomerSiteController.php
│   │           ├── NotificationController.php
│   │           └── DeviceTokenController.php
│   ├── Middleware/
│   │   ├── EnsureUserHasRole.php
│   │   ├── EnsureUserIsActive.php
│   │   └── ForceJsonResponse.php
│   ├── Requests/                   # Shared or role-specific FormRequests
│   │   ├── Complaint/
│   │   ├── Appointment/
│   │   ├── Technician/
│   │   └── Auth/
│   └── Resources/
│       └── V1/                     # API Resource transformers
├── Listeners/                      # Queueable event subscribers/listeners
├── Models/                         # Eloquent models, casts, relationships, local scopes
├── Notifications/                  # Database + Mail + FCM channels
│   └── Channels/
│       └── FcmChannel.php
├── Policies/                       # Resource-level authorization (web + API)
├── Repositories/                   # ONLY for complex geo/reporting/schedule queries
│   ├── Contracts/
│   └── Eloquent/
│       ├── TechnicianDispatchRepository.php
│       └── ServiceAnalyticsRepository.php
└── Services/                       # Transactional business workflows
    ├── AuthService.php
    ├── ComplaintService.php
    ├── AppointmentService.php
    ├── DispatchService.php
    ├── TechnicianLocationService.php
    ├── AttachmentService.php
    └── NotificationDispatchService.php
```

> **Repository Policy:** Standard single-model CRUD uses Eloquent + Services directly to avoid thin 1:1 pass-through boilerplate. Repositories (`app/Repositories/`) are introduced **only** where queries span spatial distance calculations, availability slot intersections, or multi-table KPI aggregations.

---

## 4. User Role Architecture

The system uses a clean, single-role-per-user RBAC model backed by a `UserRole` string enum on `users.role`, paired with specialized profile tables (`technician_profiles`, `customer_profiles`) and Laravel Policies.

### Role Definitions

| Role (`UserRole` enum) | Primary Interface | Responsibilities & Capabilities |
| :--- | :--- | :--- |
| **`admin`** | Web Console | Full system control: user & technician management, service categories, SLA configuration, operational reports, full complaint/appointment override, audit log visibility. |
| **`dispatcher`** (Staff / Service Coordinator) | Web Console | Operational hub: triage incoming complaints, verify customer sites, assign technicians, schedule/reschedule appointments, monitor live technician map, close resolved tickets. |
| **`technician`** | Flutter Mobile App (and optional read-only web fallback) | View assigned appointments/complaints, toggle duty status, stream GPS location while on duty, update visit status (`en_route` -> `checked_in` -> `in_progress` -> `completed`), log work notes, upload field photos, capture customer completion confirmation. |
| **`customer`** | Web Portal & Flutter Mobile App | Manage own sites/addresses, submit complaints with photos/videos, track complaint status & assigned technician ETA (when en-route), view appointment history, rate completed service. |

### Role & Authorization Enforcement
1. **Enum-Backed Role Column (`users.role`):** Fast, zero-join role checks, type-safe via `App\Enums\UserRole`.
2. **Account Status Flag (`users.is_active`):** Enforced via `EnsureUserIsActive` middleware on both Web and API routes; deactivating a user immediately blocks sessions and triggers Sanctum token revocation.
3. **Route-Level Role Middleware (`role:admin,dispatcher`):** Implemented in `EnsureUserHasRole`, registered cleanly via alias in `bootstrap/app.php`.
4. **Resource-Level Policies (`ComplaintPolicy`, `AppointmentPolicy`, `CustomerSitePolicy`, `AttachmentPolicy`):**
   - `customer` can only view/create complaints and sites belonging to their `customer_profile_id`.
   - `technician` can only view/update appointments assigned to them (and complaints linked to those appointments), and cannot reassign jobs or close complaints outright.
   - `dispatcher` and `admin` have operational access across records, with destructive/configuration actions restricted to `admin`.
5. **Future Expansion Path:** If granular per-permission overrides are needed later, a `permissions` pivot or Spatie Permission integration can wrap the `UserPolicy` / `User::hasRole()` abstraction without rewriting controllers or services.

---

## 5. Web Application Architecture

The Web Application serves **Admins, Dispatchers, and Web Customers** using server-rendered **Laravel Blade + Tailwind CSS v4 + Vite** (with lightweight **Alpine.js** added only where needed for interactive dropdowns, modals, and live dispatch polling).

### Route & Layout Separation
- **Public / Auth Routes:** `/login`, `/register` (customer self-registration, configurable), `/forgot-password`, `/reset-password`.
- **Operations Console (`/admin/*` & `/dispatch/*`):**
  - Role-gated (`auth`, `active`, `role:admin,dispatcher`).
  - Modules:
    - **Operations Dashboard:** Open/SLA-at-risk complaints, today's appointments, active technicians summary.
    - **Complaint Triage & Management:** Filterable queue (status, priority, category, date), complaint detail timeline, status transitions, attachment viewer.
    - **Dispatch & Calendar Board:** Technician availability view, appointment scheduling, conflict warnings, reassignment.
    - **Live Technician Map:** Interactive map (Leaflet.js + OpenStreetMap tiles, no mandatory paid key) polling `/dispatch/technicians/live-locations` (or WebSocket broadcast in Phase 6+) showing duty status, last GPS timestamp, and active appointment.
    - **Master Data (Admin only):** Users, Technician Profiles/Skills, Customer Directory & Sites, Service Categories.
- **Customer Web Portal (`/portal/*`):**
  - Role-gated (`auth`, `active`, `role:customer`).
  - Submit new complaint, track active tickets, view scheduled visits, approve/rate resolution.

### Web Controller Pattern
- Thin controllers inside `App\Http\Controllers\Web\*`.
- Validation via `FormRequest`, authorization via `$this->authorize(...)`, business execution via injected `Service`, and PRG (Post-Redirect-Get) responses with flash notifications.

---

## 6. Flutter API Architecture

The Flutter mobile application (supporting Technician and/or Customer flows) communicates over a versioned JSON REST API under `/api/v1`.

### API Standards & Conventions
- **Prefix & Versioning:** `/api/v1/...` configured in `bootstrap/app.php` (or `routes/api.php` route group `prefix('v1')->name('api.v1.')`).
- **Content Negotiation:** `ForceJsonResponse` middleware ensures `Accept: application/json` on all `/api/*` requests so validation/auth errors never redirect to HTML login pages.
- **Standardized Response Envelope:**
  - **Success:**
    ```json
    {
      "success": true,
      "message": "Appointment checked in successfully.",
      "data": { ... },
      "meta": { "pagination": { ... } }
    }
    ```
  - **Error (Centralized in `bootstrap/app.php` `withExceptions`):**
    ```json
    {
      "success": false,
      "message": "Invalid status transition.",
      "error_code": "INVALID_STATE_TRANSITION",
      "errors": {}
    }
    ```
- **API Resources:** All responses pass through `App\Http\Resources\V1\*` to guarantee explicit field contracts, ISO-8601 UTC timestamps, enum label/value formatting, and no accidental exposure of hidden model attributes.
- **Media Upload Strategy:** Multipart `POST` endpoints (`multipart/form-data`) with strict MIME/size rules, stored on the `private` disk and served via signed temporary URLs or policy-authorized streaming endpoints (`/api/v1/attachments/{attachment}`).

### Core `/api/v1` Endpoint Map

| Group | Endpoints | Roles |
| :--- | :--- | :--- |
| **Auth & Profile** | `POST /auth/login`, `POST /auth/logout`, `POST /auth/logout-all`, `GET /auth/me`, `PUT /auth/password`, `POST /device-tokens`, `DELETE /device-tokens/{token}` | Authenticated (`login` public) |
| **Customer Portal** | `GET/POST /sites`, `PUT/DELETE /sites/{site}`, `GET/POST /complaints`, `GET /complaints/{complaint}`, `POST /complaints/{complaint}/attachments`, `POST /complaints/{complaint}/feedback`, `GET /appointments` | `customer` |
| **Technician Field Ops** | `PATCH /technician/duty-status`, `POST /technician/location`, `POST /technician/locations/batch`, `GET /technician/appointments`, `GET /technician/appointments/{appointment}`, `PATCH /technician/appointments/{appointment}/status`, `POST /technician/appointments/{appointment}/work-logs`, `POST /technician/appointments/{appointment}/attachments` | `technician` |
| **Notifications** | `GET /notifications`, `GET /notifications/unread-count`, `PATCH /notifications/{id}/read`, `POST /notifications/read-all` | All authenticated |
| **Reference Data** | `GET /service-categories`, `GET /equipment-categories` | Authenticated |

### Rate Limiting Strategy
Defined in `AppServiceProvider::boot()` via `RateLimiter`:
- `auth-login`: 5 attempts / minute per IP + email/phone combination.
- `api-general`: 60 requests / minute per authenticated user.
- `location-tracking`: 30 requests / minute per technician (supports up to ~2-second burst or batch uploads without hitting general API limits).
- `media-upload`: 20 requests / minute per user.

---

## 7. Authentication Architecture

The system runs **Laravel Sanctum 4** in dual mode:

```mermaid
flowchart LR
    subgraph WebClient["Web Browser (Blade)"]
        WC["Session Cookie + CSRF Token"]
    end

    subgraph MobileClient["Flutter Mobile App"]
        MC["Bearer Token<br/>(Authorization: Bearer &lt;token&gt;)"]
    end

    WC -->|"web guard (database sessions)"| USER["App\Models\User<br/>(HasApiTokens, role, is_active)"]
    MC -->|"auth:sanctum guard<br/>(personal_access_tokens)"| USER
```

### Design Details
1. **`App\Models\User` Updates (in Phase 1):**
   - Add `Laravel\Sanctum\HasApiTokens` trait.
   - Support login via `email` or `phone` (field technicians and customers frequently authenticate by mobile number or email).
2. **Web Authentication:**
   - Standard stateful Laravel session authentication (`web` guard, `SESSION_DRIVER=database`), CSRF protection, session regeneration on login, session invalidation on logout.
3. **Flutter Mobile Authentication:**
   - `POST /api/v1/auth/login` accepts `identifier` (email or phone), `password`, `device_name`, and optional `fcm_token`.
   - Verifies credentials and `is_active === true`.
   - Issues a Sanctum Personal Access Token scoped with role-derived abilities (e.g., `role:technician`, `location:write`) and configurable expiration (e.g., 30 days in `config/sanctum.php`, rather than `null` forever).
   - **Device & Token Hygiene:**
     - `POST /api/v1/auth/logout` revokes only the **current** access token (`$request->user()->currentAccessToken()->delete()`) and unregisters the associated FCM device token.
     - `POST /api/v1/auth/logout-all` revokes all tokens for the user.
     - Admin deactivation of a user immediately deletes all rows in `personal_access_tokens` and `sessions` for that user.

---

## 8. Database Architecture

Designed for **MySQL 8+** (`utf8mb4_unicode_ci`), normalized cleanly for a single company, with explicit foreign keys, strategic composite indexes, and immutable audit/history logs.

### Entity Relationship Diagram

```mermaid
erDiagram
    users ||--o| customer_profiles : "has (if customer)"
    users ||--o| technician_profiles : "has (if technician)"
    users ||--o{ device_tokens : "registers"
    users ||--o{ notifications : "receives"
    users ||--o{ personal_access_tokens : "owns"

    customer_profiles ||--o{ customer_sites : "owns"
    customer_profiles ||--o{ complaints : "submits"
    customer_sites ||--o{ complaints : "located_at"
    service_categories ||--o{ complaints : "categorizes"

    complaints ||--o{ complaint_status_logs : "audits"
    complaints ||--o{ appointments : "fulfilled_by"
    complaints ||--o{ attachments : "polymorphic"

    technician_profiles ||--o{ appointments : "assigned_to"
    technician_profiles ||--o{ technician_locations : "streams"

    appointments ||--o{ appointment_work_logs : "records"
    appointments ||--o{ technician_locations : "contextualizes"
    appointments ||--o{ attachments : "polymorphic"
```

### Table Specifications

1. **`users`** (extending existing migration)
   - `id`, `name`, `email` (unique, nullable if phone-only customer allowed or required unique), `phone` (unique, indexed), `role` (`string(30)`, indexed — backed by `UserRole`), `is_active` (`boolean`, default `true`, indexed), `avatar_path` (nullable), `last_login_at`, `email_verified_at`, `password`, `remember_token`, `timestamps`, `softDeletes`.
2. **`customer_profiles`**
   - `id`, `user_id` (FK unique -> `users.id`), `customer_type` (`individual` | `business`), `company_name` (nullable), `billing_address` (nullable), `notes` (nullable), `timestamps`.
3. **`technician_profiles`**
   - `id`, `user_id` (FK unique -> `users.id`), `employee_code` (unique), `specialization` (JSON or comma/pivot: CCTV, Fiber, Networking, Access Control), `duty_status` (`string(20)` — `TechnicianDutyStatus`, indexed), `current_latitude` (`decimal(10,7)`, nullable), `current_longitude` (`decimal(10,7)`, nullable), `location_accuracy_m` (`float`, nullable), `location_updated_at` (`timestamp`, nullable, indexed), `vehicle_number` (nullable), `timestamps`.
4. **`customer_sites`**
   - `id`, `customer_profile_id` (FK -> `customer_profiles.id`), `site_name` (e.g., "Main Warehouse"), `contact_person`, `contact_phone`, `address_line`, `city`, `postal_code`, `latitude` (`decimal(10,7)`, nullable), `longitude` (`decimal(10,7)`, nullable), `installed_equipment_summary` (`text`, nullable), `is_default` (`boolean`), `timestamps`, `softDeletes`.
5. **`service_categories`**
   - `id`, `name` (e.g., "Camera Offline / No Video", "NVR Storage Failure", "LAN / PoE Switch Issue"), `slug` (unique), `equipment_category` (`EquipmentCategory`), `default_sla_hours` (`unsignedSmallInteger`), `is_active` (`boolean`), `timestamps`.
6. **`complaints`**
   - `id`, `ticket_number` (unique string, e.g., `CMP-2026-000142`), `customer_profile_id` (FK), `customer_site_id` (FK), `service_category_id` (FK), `created_by_user_id` (FK -> `users.id`, captures self-service vs dispatcher-logged), `assigned_dispatcher_id` (FK nullable -> `users.id`), `title`, `description`, `priority` (`string(20)` — `ComplaintPriority`), `status` (`string(30)` — `ComplaintStatus`), `sla_due_at` (`timestamp`, nullable), `resolved_at`, `closed_at`, `customer_rating` (`unsignedTinyInteger`, nullable), `customer_feedback` (`text`, nullable), `timestamps`, `softDeletes`.
   - **Composite Indexes:** `(status, priority)`, `(customer_profile_id, status)`, `(sla_due_at, status)`.
7. **`complaint_status_logs`** (Append-only audit trail)
   - `id`, `complaint_id` (FK), `changed_by_user_id` (FK), `from_status` (nullable), `to_status`, `remarks` (nullable), `metadata` (`json`, nullable), `created_at`.
8. **`appointments`**
   - `id`, `appointment_number` (unique string, e.g., `APT-2026-000210`), `complaint_id` (FK nullable -> `complaints.id`, allowing standalone installation/AMC visits too), `customer_site_id` (FK), `technician_profile_id` (FK nullable -> `technician_profiles.id`), `scheduled_by_user_id` (FK -> `users.id`), `scheduled_start_at` (`timestamp`, indexed), `scheduled_end_at` (`timestamp`), `status` (`string(30)` — `AppointmentStatus`), `en_route_at`, `checked_in_at`, `started_at`, `completed_at`, `cancelled_at`, `cancellation_reason` (nullable), `reschedule_count` (`unsignedTinyInteger`, default `0`), `check_in_latitude` (`decimal(10,7)`, nullable), `check_in_longitude` (`decimal(10,7)`, nullable), `customer_signature_path` (nullable), `completion_otp_verified_at` (nullable), `timestamps`, `softDeletes`.
   - **Composite Indexes:** `(technician_profile_id, status, scheduled_start_at)`, `(complaint_id, status)`.
9. **`appointment_work_logs`**
   - `id`, `appointment_id` (FK), `technician_profile_id` (FK), `work_summary` (`text`), `parts_used` (`json`, nullable — e.g. RJ45 connectors, 12V PSU, 4TB HDD), `is_issue_resolved` (`boolean`), `follow_up_required` (`boolean`), `follow_up_notes` (`text`, nullable), `created_at`, `updated_at`.
10. **`attachments`** (Polymorphic: `attachable_type`, `attachable_id` -> `Complaint` or `Appointment`)
    - `id`, `attachable_type`, `attachable_id`, `uploaded_by_user_id` (FK), `context` (`complaint_evidence` | `before_work` | `after_work` | `signature`), `disk` (`private`), `file_path`, `original_name`, `mime_type`, `size_bytes`, `created_at`.
11. **`technician_locations`** (Time-series GPS log)
    - `id` (`bigIncrements`), `technician_profile_id` (FK), `appointment_id` (FK nullable), `latitude` (`decimal(10,7)`), `longitude` (`decimal(10,7)`), `accuracy_m` (`float`, nullable), `speed_mps` (`float`, nullable), `heading_deg` (`float`, nullable), `battery_level` (`unsignedTinyInteger`, nullable), `recorded_at` (`timestamp` — device capture time), `created_at` (server ingest time).
    - **Indexes:** `(technician_profile_id, recorded_at)` and `(appointment_id, recorded_at)` for fast route replay and pruning.
12. **`device_tokens`**
    - `id`, `user_id` (FK), `platform` (`android` | `ios`), `fcm_token` (`string(512)`), `device_id` (`string(191)`, nullable), `last_active_at` (`timestamp`), `timestamps`.
    - **Unique Index:** `(user_id, fcm_token(191))` or hashed token index (`token_hash` CHAR(64) unique) to avoid MySQL key-length limits on long FCM tokens.
13. **`notifications`** (Standard Laravel `notifications` table: `uuid` PK, `type`, `notifiable` morphs, `data` JSON/text, `read_at`, `timestamps`).

---

## 9. Complaint Lifecycle

Complaints follow a strictly validated state machine enforced inside `ComplaintStatus` enum (`canTransitionTo()`) and `ComplaintService` within a database transaction.

```mermaid
stateDiagram-v2
    [*] --> submitted : Customer or Dispatcher creates
    submitted --> acknowledged : Dispatcher reviews
    submitted --> assigned : Dispatcher assigns & schedules
    submitted --> cancelled : Customer/Dispatcher cancels

    acknowledged --> assigned : Appointment scheduled
    acknowledged --> cancelled : Dispatcher cancels

    assigned --> in_progress : Technician checks in / starts work
    assigned --> cancelled : Dispatcher cancels

    in_progress --> resolved : Work completed & issue fixed
    in_progress --> assigned : Follow-up visit needed

    resolved --> closed : Customer confirms or auto-close SLA
    resolved --> reopened : Customer reports issue persists

    reopened --> assigned : Re-dispatched
    reopened --> cancelled : Dispatcher cancels

    closed --> [*]
    cancelled --> [*]
```

### Lifecycle Rules
- **Ticket Number Generation:** Generated atomically inside `ComplaintService` (e.g., `CMP-YYYY-XXXXXX`).
- **SLA Calculation:** `sla_due_at` is computed on creation from `service_categories.default_sla_hours` adjusted by `ComplaintPriority` multiplier.
- **Auditability:** Every transition writes a `complaint_status_logs` record with actor, `from_status`, `to_status`, and optional remarks, then dispatches `ComplaintStatusChanged`.
- **Reopen Guard:** Customers may reopen a `resolved` complaint within a configurable window (e.g., 7 days); after `closed`, a new complaint must be opened.

---

## 10. Appointment Lifecycle

Decoupling **Appointments** from **Complaints** allows one complaint to span multiple technician visits (e.g., initial diagnosis + replacement hardware visit) and supports non-complaint visits (scheduled installations, annual maintenance).

```mermaid
stateDiagram-v2
    [*] --> scheduled : Dispatcher creates visit
    scheduled --> confirmed : Technician accepts
    scheduled --> rescheduled : Time/Technician changed
    scheduled --> cancelled : Visit cancelled

    rescheduled --> confirmed : Technician accepts new slot
    rescheduled --> cancelled : Visit cancelled

    confirmed --> en_route : Technician starts travel
    confirmed --> rescheduled : Rescheduled before travel
    confirmed --> cancelled : Visit cancelled

    en_route --> checked_in : Arrived at site (GPS captured)
    en_route --> no_show : Customer unavailable at site
    en_route --> cancelled : Emergency cancellation

    checked_in --> in_progress : Work started
    in_progress --> completed : Work log + photos saved

    no_show --> rescheduled : Dispatcher rebooks
    no_show --> cancelled : Closed out

    completed --> [*]
    cancelled --> [*]
```

### Lifecycle Rules
- **Conflict Prevention:** `AppointmentService` checks overlapping `[scheduled_start_at, scheduled_end_at]` windows for the target `technician_profile_id` across active states (`scheduled`, `confirmed`, `en_route`, `checked_in`, `in_progress`).
- **Automatic Complaint Sync:**
  - Scheduling an appointment for a `submitted`/`acknowledged` complaint transitions the complaint to `assigned`.
  - Moving an appointment to `checked_in` / `in_progress` transitions the parent complaint to `in_progress`.
  - Completing an appointment with `is_issue_resolved = true` transitions the complaint to `resolved` (or keeps it `assigned` if `follow_up_required = true`).
- **Geo Check-In Validation:** When the technician marks `checked_in`, the Flutter client sends current GPS coordinates; `AppointmentService` records `check_in_latitude/longitude` and computes distance against `customer_sites` coordinates (flagging out-of-geofence warnings without blocking emergency field work if GPS drifts indoors).

---

## 11. Technician Location Tracking Architecture

Technician tracking balances **real-time dispatch visibility**, **mobile battery/bandwidth efficiency**, and **technician privacy**.

```mermaid
sequenceDiagram
    participant App as Flutter Technician App
    participant API as POST /api/v1/technician/location
    participant Svc as TechnicianLocationService
    participant Profile as technician_profiles (Latest Snapshot)
    participant Hist as technician_locations (History Log)
    participant Web as Dispatcher Live Map (Web)

    App->>API: GPS Ping {lat, lng, accuracy, speed, battery, recorded_at, appointment_id?}
    API->>Svc: Validate duty_status & monotonically newer recorded_at
    Svc->>Profile: UPDATE current_latitude, current_longitude, location_updated_at
    Svc->>Hist: INSERT append-only breadcrumb (if moved >= min_distance or interval elapsed)
    API-->>App: 202 Accepted

    loop Every 10-15s (Phase 1-5) / Optional Reverb WS (Phase 6+)
        Web->>API: GET /dispatch/technicians/live-locations
        API->>Profile: SELECT active technicians + current active appointment
        Profile-->>Web: Render map markers & staleness indicator
    end
```

### Key Design Decisions
1. **Two-Tier Storage:**
   - **Hot Snapshot (`technician_profiles.current_latitude/longitude/location_updated_at`):** Enables O(1) dispatch map reads and nearest-technician Haversine queries without scanning millions of history rows.
   - **Cold History (`technician_locations`):** Append-only trail used for route playback, SLA dispute verification, and field mileage auditing. To prevent table bloat, `TechnicianLocationService` ignores duplicate stationary pings (< 15m movement within 60s) unless accuracy improved significantly.
2. **Duty-Scoped Privacy:**
   - Location ingestion is **rejected (403/422)** if the technician's `duty_status` is `off_duty`. Tracking is active only while `available` or `busy` (on shift / `en_route`).
3. **Offline Resilience (Flutter Batch Endpoint):**
   - `POST /api/v1/technician/locations/batch` accepts up to 50 queued GPS points when a technician regains cellular signal in basements/server rooms; points are sorted by `recorded_at`, inserted into history, and `technician_profiles` is updated only if the newest `recorded_at` is greater than `location_updated_at`.
4. **Transport Evolution:**
   - **Initial:** HTTP polling from the Dispatcher Web Map every 10–15 seconds (zero extra WebSocket daemon needed).
   - **Future Upgrade:** `TechnicianLocationUpdated` event already abstracts broadcasting, allowing drop-in activation of **Laravel Reverb** (`BROADCAST_CONNECTION=reverb`) when real-time sub-second map updates are desired.
5. **Data Retention:** Scheduled Artisan command (`locations:prune`) purges `technician_locations` older than a configurable retention period (e.g., 90 days).

---

## 12. Notification Architecture

Notifications are **asynchronous and event-driven** so HTTP request latency remains low even when external email or push providers are slow.

```mermaid
flowchart LR
    SVC["Domain Service<br/>(DB Transaction Commit)"] -->|DB::afterCommit| EVT["Domain Event<br/>(e.g., TechnicianAssigned)"]
    EVT --> LST["Queued Listener<br/>(ShouldQueue)"]
    LST --> NOTIF["Laravel Notification Class"]
    NOTIF --> CH_DB["Database Channel<br/>(notifications table)"]
    NOTIF --> CH_MAIL["Mail Channel<br/>(SMTP / SES)"]
    NOTIF --> CH_FCM["Custom FcmChannel<br/>(device_tokens -> Firebase HTTP v1)"]
```

### Design Details
- **`DB::afterCommit` Dispatching:** Events are dispatched after database transactions commit so queued workers never fail reading uncommitted rows.
- **Channels:**
  1. `database`: Always enabled for Web Bell and Flutter In-App Notification Inbox.
  2. `mail`: Used for formal customer ticket receipts, password resets, and SLA breach escalations to admins.
  3. `FcmChannel`: Custom Laravel Notification Channel sending Firebase Cloud Messaging (HTTP v1 API) push payloads to active `device_tokens` for the target user, automatically pruning unregistered/invalid FCM tokens (`UNREGISTERED` / `404` responses).
- **Key Notification Triggers:**
  - Complaint submitted -> Customer confirmation + Dispatcher alert.
  - Technician assigned / Appointment scheduled -> Technician push + Customer email/push.
  - Technician `en_route` -> Customer push ("Technician is on the way").
  - Complaint `resolved` -> Customer notification requesting confirmation/rating.
  - SLA threshold warning / breach -> Dispatcher & Admin escalation alert.

---

## 13. Security Architecture

| Security Layer | Implementation Strategy |
| :--- | :--- |
| **Authentication & Tokens** | Sanctum cookie/CSRF for Web (`session` guard); Sanctum Personal Access Tokens with explicit expiration and abilities for Flutter (`auth:sanctum`). Passwords hashed with `BCRYPT_ROUNDS=12`. |
| **Authorization (RBAC + Ownership)** | `EnsureUserIsActive` + `EnsureUserHasRole` middleware on routes, plus `Policy` classes (`ComplaintPolicy`, `AppointmentPolicy`, `CustomerSitePolicy`, `AttachmentPolicy`) verifying ownership/assignment on every single-record action. |
| **Input Validation & Mass Assignment** | Strict Laravel `FormRequest` classes for every Web and API write endpoint; explicit `$fillable` arrays on all models (never `$guarded = []`). |
| **File Upload & Media Privacy** | Complaint evidence, work photos, and signatures are stored on the **`private` filesystem disk** (`storage/app/private`), validated by strict MIME whitelist (`jpeg`, `png`, `webp`, `pdf`, `mp4`) and max size, and served only through policy-authorized controller download/stream routes (never exposed publicly via `/storage/` symlink). |
| **API Hardening & Rate Limiting** | Strict rate limiters (`auth-login`, `location-tracking`, `media-upload`, `api-general`), `ForceJsonResponse` middleware, no stack traces or SQL errors leaked when `APP_DEBUG=false`. |
| **Location & PII Privacy** | Technicians can only submit locations for themselves (`$request->user()->technicianProfile`), only while on duty. Customers can see technician live ETA/location **only** when their linked appointment is actively `en_route`. |
| **Auditability** | Immutable `complaint_status_logs` and timestamped appointment transitions record who performed every operational change. |

---

## 14. Development Phases

| Phase | Scope & Deliverables | Verification Gate |
| :--- | :--- | :--- |
| **Phase 1: Core Foundation, Auth & RBAC** | `UserRole` & core enums; `User` updates (`HasApiTokens`, `phone`, `role`, `is_active`); `customer_profiles` & `technician_profiles` migrations; `EnsureUserHasRole`, `EnsureUserIsActive`, `ForceJsonResponse`; Web Auth + API `/v1/auth/*` endpoints; standardized API exception formatting; seeders (Admin, Dispatcher, Technician, Customer). | PHPUnit feature tests for Web & API login, token revocation, inactive-user blocking, and role middleware. |
| **Phase 2: Customer, Sites & Service Catalog** | `service_categories`, `customer_sites`, `ServiceCategory` & `CustomerSite` models/policies/services; Admin/Dispatcher CRUD (Web); Customer site management (Web Portal + Flutter `/api/v1/sites`). | Feature tests for site ownership policies and catalog endpoints. |
| **Phase 3: Complaint Lifecycle & Private Attachments** | `complaints`, `complaint_status_logs`, `attachments` tables; `ComplaintService`, `AttachmentService`, `ComplaintPolicy`, `ComplaintResource`; Web triage views & customer portal submission; API `/api/v1/complaints` + authorized attachment streaming. | Unit tests for `ComplaintStatus` transitions; feature tests for SLA calculation, audit logging, and attachment authorization. |
| **Phase 4: Appointment Scheduling & Technician Field Ops** | `appointments`, `appointment_work_logs`; `AppointmentService` (slot conflict checks, complaint status synchronization), `TechnicianDispatchRepository`; Web dispatch board; API `/api/v1/technician/appointments` & status/work-log/check-in endpoints. | Feature tests for overlapping appointment rejection, state transitions, and complaint auto-sync. |
| **Phase 5: Technician Live Location Tracking** | `technician_locations` table; `TechnicianLocationService` (duty guard, stationary deduplication, batch sync, O(1) snapshot update); API `/api/v1/technician/location` & `/locations/batch`; Web live map endpoint + Leaflet.js dispatch map; `locations:prune` scheduled command. | Feature tests for off-duty rejection, out-of-order batch timestamps, and nearest-technician query accuracy. |
| **Phase 6: Event-Driven Notifications & FCM** | `device_tokens` table; Domain Events & Queued Listeners; `FcmChannel`; `Database` + `Mail` + `FCM` notification classes; API `/api/v1/notifications` & `/device-tokens`; Web notification bell. | Feature tests using `Notification::fake()` and `Event::fake()` across complaint & appointment flows. |
| **Phase 7: Reporting, Hardening & Production Readiness** | `ServiceAnalyticsRepository` & Admin KPI dashboard (SLA compliance, technician utilization, resolution times); rate-limit tuning; Pint code-style enforcement; full PHPUnit regression suite; deployment checklist (`APP_DEBUG=false`, queue supervisor, scheduler cron). | Full `php artisan test` pass + `./vendor/bin/pint --test` clean. |
