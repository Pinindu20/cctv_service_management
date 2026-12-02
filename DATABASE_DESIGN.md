# Database Design — CCTV & Network Service Management System

**Target RDBMS:** MySQL 8.0+ (`InnoDB`, `utf8mb4` / `utf8mb4_unicode_ci`)  
**Scope:** Single-company deployment (cleanly structured without premature multi-tenancy)  
**Companion ERD:** [database/ERD.md](database/ERD.md)

---

## 1. Global Design Conventions

1. **Primary Keys:** `BIGINT UNSIGNED AUTO_INCREMENT` (`id`) on all relational tables; `CHAR(36)` UUID `id` on Laravel's `notifications` table per framework convention.
2. **Timestamps & Timezones:**
   - Every stored `TIMESTAMP` / `DATETIME` column is persisted in **UTC (`+00:00`)** (`config/app.php` `timezone => 'UTC'`).
   - User-facing presentation (Web Blade views and API Resource formatted display attributes) converts timestamps to **`Asia/Colombo` (`UTC+05:30`)** (configured via `system_settings`).
   - All mutable domain tables include `created_at` and `updated_at`; append-only audit/telemetry tables (`complaint_status_histories`, `technician_location_updates`, `activity_logs`) use `created_at` only.
3. **Soft Deletes & Historical Preservation:**
   - Core entity tables (`users`, `customers`, `customer_worksites`, `customer_contacts`, `customer_assets`, `technicians`, `complaints`, `service_visits`, `service_reports`, `preventive_maintenance_schedules`) include `deleted_at` (`softDeletes`) and/or `is_active` flags.
   - Historical foreign keys use **`ON DELETE RESTRICT`** so deactivating a user, customer, or technician never cascades and destroys historical complaints, visits, reports, or asset maintenance logs.
4. **Geolocation Coordinates:**
   - `latitude` and `longitude` use `DECIMAL(10, 7)` (covers `-90.0000000` to `+90.0000000` and `-180.0000000` to `+180.0000000` with ~1.1 cm precision).
5. **Single Primary Role + Spatie RBAC:**
   - `users.primary_role_id` (`NOT NULL`, FK -> `roles.id`) enforces at the schema level that every user has exactly one primary role, while Spatie Laravel Permission tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`) handle role-permission checks and synchronization.
6. **Note on Existing Framework Support Tables:**
   - `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, and `failed_jobs` already exist from Laravel's baseline migrations and remain untouched.

---

## 2. Complete Table & Column Specifications

### 2.1 Authentication & Authorization (Spatie Laravel Permission + Laravel Sanctum)

#### 1. `users`
Core identity and authentication table for all actors (Admin, Dispatcher, Technician, Customer).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Unique user ID |
| `primary_role_id` | `BIGINT UNSIGNED` | FK -> `roles.id`, NOT NULL, `ON DELETE RESTRICT` | Enforces one primary role per user |
| `name` | `VARCHAR(150)` | NOT NULL | Full display name |
| `email` | `VARCHAR(191)` | UNIQUE, NULLABLE | Email address (optional if phone-only customer, unique when set) |
| `phone` | `VARCHAR(20)` | UNIQUE, NOT NULL | Primary mobile number (E.164 or local normalized format) |
| `password` | `VARCHAR(255)` | NOT NULL | Bcrypt password hash |
| `avatar_path` | `VARCHAR(255)` | NULLABLE | Profile image path |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Account active status (`0` blocks login & revokes tokens) |
| `deactivated_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when deactivated |
| `last_login_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of last successful login |
| `email_verified_at` | `TIMESTAMP` | NULLABLE | Email verification timestamp (UTC) |
| `remember_token` | `VARCHAR(100)` | NULLABLE | Web session remember token |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp (UTC) |

**Indexes:** `PRIMARY(id)`, `UNIQUE(email)`, `UNIQUE(phone)`, `INDEX(primary_role_id, is_active)`, `INDEX(deleted_at)`.

#### 2. `roles` *(Spatie Laravel Permission)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Role ID |
| `name` | `VARCHAR(125)` | NOT NULL | Canonical role key (`admin`, `dispatcher`, `technician`, `customer`) |
| `guard_name` | `VARCHAR(125)` | NOT NULL, DEFAULT `'web'` | Auth guard name |
| `display_name` | `VARCHAR(125)` | NULLABLE | Human-readable role label |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(name, guard_name)`.

#### 3. `permissions` *(Spatie Laravel Permission)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Permission ID |
| `name` | `VARCHAR(125)` | NOT NULL | Granular permission key (e.g., `complaints.assign`, `visits.complete`) |
| `guard_name` | `VARCHAR(125)` | NOT NULL, DEFAULT `'web'` | Auth guard name |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(name, guard_name)`.

#### 4. `model_has_roles` *(Spatie Laravel Permission)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `role_id` | `BIGINT UNSIGNED` | FK -> `roles.id`, NOT NULL, `ON DELETE CASCADE` | Role reference |
| `model_type` | `VARCHAR(191)` | NOT NULL | Polymorphic model class (`App\Models\User`) |
| `model_id` | `BIGINT UNSIGNED` | NOT NULL | Model ID (`users.id`) |

**Indexes:** `PRIMARY(role_id, model_id, model_type)`, `INDEX(model_id, model_type)`.

#### 5. `model_has_permissions` *(Spatie Laravel Permission)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `permission_id` | `BIGINT UNSIGNED` | FK -> `permissions.id`, NOT NULL, `ON DELETE CASCADE` | Permission reference |
| `model_type` | `VARCHAR(191)` | NOT NULL | Polymorphic model class |
| `model_id` | `BIGINT UNSIGNED` | NOT NULL | Model ID |

**Indexes:** `PRIMARY(permission_id, model_id, model_type)`, `INDEX(model_id, model_type)`.

#### 6. `role_has_permissions` *(Spatie Laravel Permission)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `permission_id` | `BIGINT UNSIGNED` | FK -> `permissions.id`, NOT NULL, `ON DELETE CASCADE` | Permission reference |
| `role_id` | `BIGINT UNSIGNED` | FK -> `roles.id`, NOT NULL, `ON DELETE CASCADE` | Role reference |

**Indexes:** `PRIMARY(permission_id, role_id)`.

#### 7. `personal_access_tokens` *(Laravel Sanctum — already migrated)*
| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Token ID |
| `tokenable_type` | `VARCHAR(255)` | NOT NULL | `App\Models\User` |
| `tokenable_id` | `BIGINT UNSIGNED` | NOT NULL | `users.id` |
| `name` | `TEXT` | NOT NULL | Device / client label (e.g. `Pixel-7-TechnicianApp`) |
| `token` | `VARCHAR(64)` | UNIQUE, NOT NULL | SHA-256 token hash |
| `abilities` | `TEXT` | NULLABLE | JSON array of token abilities |
| `last_used_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of last API call |
| `expires_at` | `TIMESTAMP` | NULLABLE, INDEX | UTC token expiration timestamp |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(token)`, `INDEX(tokenable_type, tokenable_id)`, `INDEX(expires_at)`.

---

### 2.2 Customer Management

#### 8. `districts`
Geographic administrative districts (e.g., Colombo, Gampaha, Kandy).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | District ID |
| `name` | `VARCHAR(100)` | UNIQUE, NOT NULL | District name |
| `code` | `VARCHAR(20)` | UNIQUE, NULLABLE | Short district code |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Serviceability flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

#### 9. `towns`
Towns/cities within each district.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Town ID |
| `district_id` | `BIGINT UNSIGNED` | FK -> `districts.id`, NOT NULL, `ON DELETE RESTRICT` | Parent district |
| `name` | `VARCHAR(120)` | NOT NULL | Town name |
| `postal_code` | `VARCHAR(20)` | NULLABLE | Postal/ZIP code |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Serviceability flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(district_id, name)`, `INDEX(postal_code)`.

#### 10. `customers`
Customer profile extending `users` (strict 1:1 with a user account).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Customer profile ID |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, UNIQUE, NOT NULL, `ON DELETE RESTRICT` | Linked user account |
| `customer_code` | `VARCHAR(30)` | UNIQUE, NOT NULL | Human-readable code (e.g., `CUS-00012`) |
| `customer_type` | `ENUM('individual','business')` | NOT NULL, DEFAULT `'individual'` | Account classification |
| `company_name` | `VARCHAR(180)` | NULLABLE | Business/organization name |
| `tax_registration_no` | `VARCHAR(60)` | NULLABLE | Optional BRN/VAT/TIN number |
| `billing_address` | `TEXT` | NULLABLE | Billing street address |
| `notes` | `TEXT` | NULLABLE | Internal account notes |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `UNIQUE(user_id)`, `UNIQUE(customer_code)`, `INDEX(company_name)`.

#### 11. `customer_worksites`
Physical sites/locations belonging to a customer where CCTV/network infrastructure is installed.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Worksite ID |
| `customer_id` | `BIGINT UNSIGNED` | FK -> `customers.id`, NOT NULL, `ON DELETE RESTRICT` | Owning customer |
| `district_id` | `BIGINT UNSIGNED` | FK -> `districts.id`, NOT NULL, `ON DELETE RESTRICT` | Site district |
| `town_id` | `BIGINT UNSIGNED` | FK -> `towns.id`, NOT NULL, `ON DELETE RESTRICT` | Site town |
| `site_code` | `VARCHAR(40)` | UNIQUE, NOT NULL | Site reference code (e.g., `SITE-00045`) |
| `site_name` | `VARCHAR(150)` | NOT NULL | Branch/site label (e.g., "Head Office", "Warehouse B") |
| `address_line_1` | `VARCHAR(255)` | NOT NULL | Street address |
| `address_line_2` | `VARCHAR(255)` | NULLABLE | Floor/building/landmark |
| `latitude` | `DECIMAL(10, 7)` | NULLABLE | Site GPS latitude |
| `longitude` | `DECIMAL(10, 7)` | NULLABLE | Site GPS longitude |
| `access_instructions` | `TEXT` | NULLABLE | Gate pass, security desk, ladder/key instructions |
| `is_primary` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Default site indicator |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active site flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `UNIQUE(id, customer_id)` *(supports composite FK integrity from `complaints`)*, `INDEX(customer_id, is_active)`, `INDEX(district_id, town_id)`, `INDEX(latitude, longitude)`.

#### 12. `customer_contacts`
On-site point(s) of contact for each worksite.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Contact ID |
| `worksite_id` | `BIGINT UNSIGNED` | FK -> `customer_worksites.id`, NOT NULL, `ON DELETE RESTRICT` | Parent worksite |
| `name` | `VARCHAR(150)` | NOT NULL | Contact person full name |
| `designation` | `VARCHAR(100)` | NULLABLE | Role at site (e.g., IT Manager, Security Officer) |
| `phone` | `VARCHAR(20)` | NOT NULL | Primary contact phone |
| `alternate_phone` | `VARCHAR(20)` | NULLABLE | Backup phone |
| `email` | `VARCHAR(191)` | NULLABLE | Contact email |
| `is_primary` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Primary site contact flag |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active contact flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `INDEX(worksite_id, is_primary)`, `INDEX(phone)`.

---

### 2.3 Technician Management

#### 13. `technician_positions`
Job grades / technical roles (e.g., Junior CCTV Technician, Senior Network Engineer, Fiber Specialist).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Position ID |
| `name` | `VARCHAR(100)` | UNIQUE, NOT NULL | Position title |
| `code` | `VARCHAR(30)` | UNIQUE, NOT NULL | Short code (e.g., `SR_NET_ENG`) |
| `level` | `TINYINT UNSIGNED` | NOT NULL, DEFAULT `1` | Seniority/skill tier (`1..5`) |
| `description` | `TEXT` | NULLABLE | Scope of work description |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

#### 14. `technicians`
Technician profile extending `users` (strict 1:1 with a user account).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Technician profile ID |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, UNIQUE, NOT NULL, `ON DELETE RESTRICT` | Linked user account |
| `position_id` | `BIGINT UNSIGNED` | FK -> `technician_positions.id`, NOT NULL, `ON DELETE RESTRICT` | Technician grade/position |
| `employee_code` | `VARCHAR(30)` | UNIQUE, NOT NULL | Staff ID (e.g., `TECH-008`) |
| `specializations` | `JSON` | NULLABLE | Skill tags (`["cctv","nvr","fiber","switching"]`) |
| `duty_status` | `ENUM('off_duty','available','busy','on_break')` | NOT NULL, DEFAULT `'off_duty'` | Current operational duty state |
| `vehicle_number` | `VARCHAR(30)` | NULLABLE | Assigned service vehicle plate |
| `joined_at` | `DATE` | NULLABLE | Employment start date |
| `last_latitude` | `DECIMAL(10, 7)` | NULLABLE | Latest cached GPS latitude (from active tracking session) |
| `last_longitude` | `DECIMAL(10, 7)` | NULLABLE | Latest cached GPS longitude |
| `last_location_accuracy_m` | `DECIMAL(8, 2)` | NULLABLE | Latest accuracy in meters |
| `last_location_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of latest GPS ping |
| `is_available_for_dispatch` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Admin/dispatcher toggle |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `UNIQUE(user_id)`, `UNIQUE(employee_code)`, `INDEX(duty_status, is_available_for_dispatch)`, `INDEX(last_location_at)`, `INDEX(last_latitude, last_longitude)`.

#### 15. `technician_availabilities`
Recurring weekly shift schedule / working hours per technician.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Availability slot ID |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE CASCADE` | Technician reference |
| `day_of_week` | `TINYINT UNSIGNED` | NOT NULL | `0` (Sunday) to `6` (Saturday) |
| `start_time` | `TIME` | NOT NULL | Shift start time (local operational time `Asia/Colombo`) |
| `end_time` | `TIME` | NOT NULL | Shift end time |
| `is_working_day` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Whether technician works on this weekday |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(technician_id, day_of_week)`.

#### 16. `technician_leaves`
Approved/pending leave or unavailability exceptions overriding weekly schedule.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Leave record ID |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE CASCADE` | Technician reference |
| `leave_type` | `ENUM('annual','sick','casual','emergency','training')` | NOT NULL | Leave category |
| `start_date` | `DATE` | NOT NULL | Leave start date |
| `end_date` | `DATE` | NOT NULL | Leave end date (inclusive) |
| `status` | `ENUM('pending','approved','rejected','cancelled')` | NOT NULL, DEFAULT `'pending'` | Approval state |
| `reason` | `TEXT` | NULLABLE | Leave remarks |
| `approved_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NULLABLE, `ON DELETE RESTRICT` | Approving admin/dispatcher |
| `approved_at` | `TIMESTAMP` | NULLABLE | UTC approval timestamp |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(technician_id, status, start_date, end_date)`.

#### 17. `technician_service_areas`
Geographic territories assigned to a technician for smart dispatch routing.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Service area mapping ID |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE CASCADE` | Technician reference |
| `district_id` | `BIGINT UNSIGNED` | FK -> `districts.id`, NOT NULL, `ON DELETE RESTRICT` | Covered district |
| `town_id` | `BIGINT UNSIGNED` | FK -> `towns.id`, NULLABLE, `ON DELETE RESTRICT` | Optional specific town (`NULL` = entire district) |
| `is_primary_area` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Primary vs backup coverage zone |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(technician_id, district_id, town_id)`, `INDEX(district_id, town_id)`.

---

### 2.4 Complaint Management

#### 18. `complaint_categories`
Top-level issue domains (e.g., CCTV Surveillance, Network Switching & Routing, Structured Cabling, Access Control).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Category ID |
| `name` | `VARCHAR(100)` | UNIQUE, NOT NULL | Category name |
| `slug` | `VARCHAR(120)` | UNIQUE, NOT NULL | URL/API slug |
| `description` | `TEXT` | NULLABLE | Category details |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active flag |
| `sort_order` | `SMALLINT UNSIGNED` | NOT NULL, DEFAULT `0` | Display ordering |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

#### 19. `complaint_service_types`
Specific service/fault types under a category (e.g., "Camera No Video", "NVR HDD Failure", "PoE Switch Port Down", "Fiber Cut").

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Service type ID |
| `category_id` | `BIGINT UNSIGNED` | FK -> `complaint_categories.id`, NOT NULL, `ON DELETE RESTRICT` | Parent category |
| `name` | `VARCHAR(120)` | NOT NULL | Service type name |
| `slug` | `VARCHAR(140)` | UNIQUE, NOT NULL | URL/API slug |
| `estimated_duration_minutes` | `SMALLINT UNSIGNED` | NOT NULL, DEFAULT `60` | Expected on-site duration for scheduling |
| `default_sla_hours` | `SMALLINT UNSIGNED` | NOT NULL, DEFAULT `24` | Base SLA hours |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(category_id, name)`, `UNIQUE(slug)`.

#### 20. `complaint_priorities`
Priority levels driving SLA deadlines and dispatch triage order (e.g., Low, Medium, High, Critical).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Priority ID |
| `name` | `VARCHAR(50)` | UNIQUE, NOT NULL | Priority label |
| `code` | `VARCHAR(20)` | UNIQUE, NOT NULL | Canonical code (`low`, `medium`, `high`, `critical`) |
| `severity_rank` | `TINYINT UNSIGNED` | UNIQUE, NOT NULL | Ordering rank (`1` = lowest, `4` = critical) |
| `sla_response_hours` | `SMALLINT UNSIGNED` | NOT NULL | Target time to assign/respond |
| `sla_resolution_hours` | `SMALLINT UNSIGNED` | NOT NULL | Target time to resolve |
| `color_hex` | `VARCHAR(7)` | NOT NULL, DEFAULT `'#64748b'` | UI badge color |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

#### 21. `customer_assets` *(referenced by complaints & maintenance)*
Installed hardware/equipment inventory per worksite (cameras, NVRs, switches, routers, UPS, access controllers).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Asset ID |
| `worksite_id` | `BIGINT UNSIGNED` | FK -> `customer_worksites.id`, NOT NULL, `ON DELETE RESTRICT` | Installed worksite |
| `asset_tag` | `VARCHAR(50)` | UNIQUE, NOT NULL | Internal asset tag (e.g., `AST-00192`) |
| `asset_type` | `VARCHAR(80)` | NOT NULL | Device class (`ip_camera`, `nvr`, `dvr`, `poe_switch`, `router`, `ap`, `ups`) |
| `brand` | `VARCHAR(80)` | NULLABLE | Manufacturer (e.g., Hikvision, Dahua, Ubiquiti, Cisco) |
| `model` | `VARCHAR(120)` | NULLABLE | Hardware model |
| `serial_number` | `VARCHAR(120)` | NULLABLE | Manufacturer serial number |
| `location_label` | `VARCHAR(150)` | NULLABLE | Placement at site (e.g., "Server Rack 1", "Loading Bay Cam 04") |
| `installed_at` | `DATE` | NULLABLE | Installation date |
| `warranty_expires_at` | `DATE` | NULLABLE | Warranty end date |
| `status` | `ENUM('active','faulty','under_repair','decommissioned')` | NOT NULL, DEFAULT `'active'` | Current asset state |
| `specifications` | `JSON` | NULLABLE | IP/MAC/channel/capacity metadata |
| `notes` | `TEXT` | NULLABLE | Technical notes |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `UNIQUE(asset_tag)`, `INDEX(worksite_id, status)`, `INDEX(serial_number)`.

#### 22. `complaints`
Core service complaint/ticket table.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Complaint ID |
| `complaint_number` | `VARCHAR(30)` | UNIQUE, NOT NULL | Ticket number (e.g., `CMP-2026-000142`) |
| `customer_id` | `BIGINT UNSIGNED` | FK -> `customers.id`, NOT NULL, `ON DELETE RESTRICT` | Customer owner |
| `worksite_id` | `BIGINT UNSIGNED` | FK -> `customer_worksites.id`, NOT NULL, `ON DELETE RESTRICT` | Affected worksite |
| `worksite_contact_id` | `BIGINT UNSIGNED` | FK -> `customer_contacts.id`, NULLABLE, `ON DELETE RESTRICT` | Site contact person for this complaint |
| `asset_id` | `BIGINT UNSIGNED` | FK -> `customer_assets.id`, NULLABLE, `ON DELETE RESTRICT` | Specific faulty asset (if known) |
| `category_id` | `BIGINT UNSIGNED` | FK -> `complaint_categories.id`, NOT NULL, `ON DELETE RESTRICT` | Issue category |
| `service_type_id` | `BIGINT UNSIGNED` | FK -> `complaint_service_types.id`, NOT NULL, `ON DELETE RESTRICT` | Specific service type |
| `priority_id` | `BIGINT UNSIGNED` | FK -> `complaint_priorities.id`, NOT NULL, `ON DELETE RESTRICT` | Priority level |
| `reported_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | User who logged the complaint (customer or staff) |
| `source_channel` | `ENUM('web_portal','flutter_app','phone','email','walk_in')` | NOT NULL, DEFAULT `'web_portal'` | Intake channel |
| `title` | `VARCHAR(200)` | NOT NULL | Short complaint summary |
| `description` | `TEXT` | NOT NULL | Detailed fault description |
| `current_status` | `VARCHAR(40)` | NOT NULL, DEFAULT `'submitted'` | Current lifecycle status (`submitted`, `acknowledged`, `assigned`, `appointment_proposed`, `scheduled`, `in_progress`, `resolved`, `closed`, `reopened`, `cancelled`) |
| `sla_due_at` | `TIMESTAMP` | NULLABLE | Calculated SLA resolution deadline (UTC) |
| `acknowledged_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when acknowledged |
| `resolved_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when resolved |
| `closed_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when closed |
| `cancelled_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when cancelled |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes & Integrity:**
- `CONSTRAINT fk_complaints_worksite_customer FOREIGN KEY (worksite_id, customer_id) REFERENCES customer_worksites(id, customer_id)` *(guarantees the worksite belongs to the complaint's customer)*
- `UNIQUE(complaint_number)`
- `INDEX(current_status, priority_id, sla_due_at)`
- `INDEX(customer_id, current_status)`
- `INDEX(worksite_id, current_status)`

#### 23. `complaint_attachments`
Customer/staff uploaded evidence files attached to a complaint.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Attachment ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NOT NULL, `ON DELETE CASCADE` | Parent complaint |
| `uploaded_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | Uploader user |
| `disk` | `VARCHAR(30)` | NOT NULL, DEFAULT `'private'` | Storage disk |
| `file_path` | `VARCHAR(500)` | NOT NULL | Relative path on disk |
| `original_name` | `VARCHAR(255)` | NOT NULL | Client filename |
| `mime_type` | `VARCHAR(100)` | NOT NULL | Validated MIME type |
| `file_size_bytes` | `BIGINT UNSIGNED` | NOT NULL | File size in bytes |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC upload timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(complaint_id, created_at)`.

#### 24. `complaint_assignments`
Tracks technician assignment and reassignment history, enforcing **at most one active assignment per complaint**.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Assignment ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NOT NULL, `ON DELETE RESTRICT` | Target complaint |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Assigned technician |
| `assigned_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | Dispatcher/admin who assigned |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | `1` = active assignment, `0` = historical/superseded |
| `active_complaint_id` | `BIGINT UNSIGNED` | `GENERATED ALWAYS AS (IF(is_active = 1, complaint_id, NULL)) STORED` | Enforces single active assignment per complaint via unique index |
| `assigned_at` | `TIMESTAMP` | NOT NULL | UTC assignment timestamp |
| `unassigned_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when reassigned/unassigned |
| `unassignment_reason` | `VARCHAR(255)` | NULLABLE | Reason for reassignment/release |
| `notes` | `TEXT` | NULLABLE | Dispatch instructions |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(active_complaint_id)`, `INDEX(technician_id, is_active)`, `INDEX(complaint_id, assigned_at)`.

#### 25. `complaint_appointment_proposals`
Tracks proposed visit schedules between dispatchers/technicians and customers, storing attempt numbers and enforcing the **maximum 3-proposal normal scheduling rule**.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Proposal ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NOT NULL, `ON DELETE RESTRICT` | Target complaint |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Proposed technician |
| `proposed_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | User proposing the slot |
| `attempt_number` | `TINYINT UNSIGNED` | NOT NULL, `CHECK (attempt_number BETWEEN 1 AND 3)` | Attempt sequence (`1`, `2`, `3`) |
| `proposed_start_at` | `TIMESTAMP` | NOT NULL | Proposed visit start (UTC) |
| `proposed_end_at` | `TIMESTAMP` | NOT NULL | Proposed visit end (UTC) |
| `status` | `ENUM('pending','accepted','rejected','expired','cancelled')` | NOT NULL, DEFAULT `'pending'` | Proposal outcome |
| `responded_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NULLABLE, `ON DELETE RESTRICT` | Customer/dispatcher responding |
| `responded_at` | `TIMESTAMP` | NULLABLE | UTC response timestamp |
| `response_notes` | `TEXT` | NULLABLE | Rejection reason or scheduling notes |
| `expires_at` | `TIMESTAMP` | NULLABLE | Optional proposal expiry (UTC) |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes & Constraints:** `UNIQUE(complaint_id, attempt_number)`, `INDEX(complaint_id, status)`, `INDEX(technician_id, proposed_start_at)`, `CHECK (proposed_end_at > proposed_start_at)`.

#### 26. `complaint_status_histories`
Immutable audit log recording every complaint status transition.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | History record ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NOT NULL, `ON DELETE RESTRICT` | Complaint reference |
| `changed_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | Actor performing transition |
| `from_status` | `VARCHAR(40)` | NULLABLE | Previous status (`NULL` on initial creation) |
| `to_status` | `VARCHAR(40)` | NOT NULL | New status |
| `remarks` | `TEXT` | NULLABLE | Transition notes |
| `metadata` | `JSON` | NULLABLE | Contextual data (e.g., `proposal_id`, `service_visit_id`) |
| `created_at` | `TIMESTAMP` | NOT NULL | UTC transition timestamp |

**Indexes:** `INDEX(complaint_id, created_at)`, `INDEX(to_status, created_at)`.

#### 27. `complaint_comments`
Customer-visible updates and internal dispatcher/technician notes on a complaint.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Comment ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NOT NULL, `ON DELETE CASCADE` | Complaint reference |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | Author user |
| `comment` | `TEXT` | NOT NULL | Comment body |
| `is_internal` | `BOOLEAN` | NOT NULL, DEFAULT `0` | `1` = staff/technician only, `0` = visible to customer |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `INDEX(complaint_id, is_internal, created_at)`.

#### 28. `complaint_feedback`
Customer satisfaction rating and feedback after complaint resolution/closure.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Feedback ID |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, UNIQUE, NOT NULL, `ON DELETE RESTRICT` | One feedback entry per complaint |
| `customer_id` | `BIGINT UNSIGNED` | FK -> `customers.id`, NOT NULL, `ON DELETE RESTRICT` | Submitting customer |
| `rating` | `TINYINT UNSIGNED` | NOT NULL, `CHECK (rating BETWEEN 1 AND 5)` | 1–5 star rating |
| `technician_rating` | `TINYINT UNSIGNED` | NULLABLE, `CHECK (technician_rating BETWEEN 1 AND 5)` | Optional technician-specific rating |
| `comments` | `TEXT` | NULLABLE | Written feedback |
| `submitted_at` | `TIMESTAMP` | NOT NULL | UTC submission timestamp |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

---

### 2.5 Maintenance Management

#### 29. `preventive_maintenance_schedules` *(System / Maintenance bridge)*
Recurring preventive maintenance (PM) contracts/schedules per worksite or specific asset.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | PM schedule ID |
| `schedule_code` | `VARCHAR(30)` | UNIQUE, NOT NULL | Code (e.g., `PMS-2026-0012`) |
| `worksite_id` | `BIGINT UNSIGNED` | FK -> `customer_worksites.id`, NOT NULL, `ON DELETE RESTRICT` | Target worksite |
| `asset_id` | `BIGINT UNSIGNED` | FK -> `customer_assets.id`, NULLABLE, `ON DELETE RESTRICT` | Optional specific asset (`NULL` = full site PM) |
| `service_type_id` | `BIGINT UNSIGNED` | FK -> `complaint_service_types.id`, NOT NULL, `ON DELETE RESTRICT` | PM service checklist/type |
| `preferred_technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NULLABLE, `ON DELETE RESTRICT` | Default technician |
| `title` | `VARCHAR(180)` | NOT NULL | PM schedule title |
| `frequency` | `ENUM('monthly','quarterly','semi_annual','annual')` | NOT NULL | Recurrence interval |
| `interval_days` | `SMALLINT UNSIGNED` | NULLABLE | Custom day override if needed |
| `next_due_date` | `DATE` | NOT NULL | Next scheduled PM date |
| `last_completed_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of last completed PM visit |
| `checklist_template` | `JSON` | NULLABLE | Standard PM checklist items |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Active contract flag |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `INDEX(is_active, next_due_date)`, `INDEX(worksite_id, is_active)`.

#### 30. `service_visits`
Unified field-visit execution and history record for both complaint remediation and preventive maintenance visits.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Service visit ID |
| `visit_number` | `VARCHAR(30)` | UNIQUE, NOT NULL | Visit identifier (e.g., `VST-2026-000311`) |
| `visit_type` | `ENUM('complaint','preventive_maintenance','installation','follow_up')` | NOT NULL | Visit classification |
| `complaint_id` | `BIGINT UNSIGNED` | FK -> `complaints.id`, NULLABLE, `ON DELETE RESTRICT` | Linked complaint (if reactive/follow-up) |
| `proposal_id` | `BIGINT UNSIGNED` | FK -> `complaint_appointment_proposals.id`, UNIQUE, NULLABLE, `ON DELETE RESTRICT` | Accepted proposal that spawned this visit |
| `pm_schedule_id` | `BIGINT UNSIGNED` | FK -> `preventive_maintenance_schedules.id`, NULLABLE, `ON DELETE RESTRICT` | Linked PM schedule (if preventive) |
| `worksite_id` | `BIGINT UNSIGNED` | FK -> `customer_worksites.id`, NOT NULL, `ON DELETE RESTRICT` | Site visited |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Assigned field technician |
| `scheduled_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | User who confirmed/created visit |
| `scheduled_start_at` | `TIMESTAMP` | NOT NULL | Scheduled start (UTC) |
| `scheduled_end_at` | `TIMESTAMP` | NOT NULL | Scheduled end (UTC) |
| `status` | `ENUM('scheduled','en_route','arrived','in_progress','completed','incomplete','cancelled','no_show')` | NOT NULL, DEFAULT `'scheduled'` | Visit execution state |
| `en_route_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when travel started |
| `arrived_at` | `TIMESTAMP` | NULLABLE | UTC timestamp on arrival/check-in |
| `started_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when work began |
| `completed_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when completed |
| `cancelled_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when cancelled |
| `cancellation_reason` | `TEXT` | NULLABLE | Reason for cancellation/no-show |
| `check_in_latitude` | `DECIMAL(10, 7)` | NULLABLE | GPS latitude at site arrival |
| `check_in_longitude` | `DECIMAL(10, 7)` | NULLABLE | GPS longitude at site arrival |
| `check_out_latitude` | `DECIMAL(10, 7)` | NULLABLE | GPS latitude at visit completion |
| `check_out_longitude` | `DECIMAL(10, 7)` | NULLABLE | GPS longitude at visit completion |
| `notes` | `TEXT` | NULLABLE | Pre-visit dispatch notes |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `INDEX(technician_id, status, scheduled_start_at)`, `INDEX(complaint_id, status)`, `INDEX(pm_schedule_id, status)`, `INDEX(worksite_id, scheduled_start_at)`.

#### 31. `service_reports`
Formal technical completion report submitted for a service visit; must remain preserved even if technician/customer accounts are later deactivated.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Service report ID |
| `report_number` | `VARCHAR(30)` | UNIQUE, NOT NULL | Report identifier (e.g., `SR-2026-000289`) |
| `service_visit_id` | `BIGINT UNSIGNED` | FK -> `service_visits.id`, UNIQUE, NOT NULL, `ON DELETE RESTRICT` | One report per visit |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Authoring technician |
| `technician_name_snapshot` | `VARCHAR(150)` | NOT NULL | Preserved display name for historical reports |
| `diagnosis` | `TEXT` | NULLABLE | Root cause / technical findings |
| `work_performed` | `TEXT` | NOT NULL | Detailed actions completed |
| `recommendations` | `TEXT` | NULLABLE | Preventive/upgrade recommendations |
| `resolution_outcome` | `ENUM('resolved','partially_resolved','parts_required','escalated','unresolvable')` | NOT NULL | Technical outcome |
| `requires_follow_up` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Follow-up visit required flag |
| `customer_representative_name` | `VARCHAR(150)` | NULLABLE | Name of site rep signing off |
| `customer_representative_phone` | `VARCHAR(20)` | NULLABLE | Contact of signing rep |
| `customer_signature_path` | `VARCHAR(500)` | NULLABLE | Private disk path to captured signature image |
| `signed_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of customer sign-off |
| `submitted_at` | `TIMESTAMP` | NOT NULL | UTC timestamp of report submission |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |
| `deleted_at` | `TIMESTAMP` | NULLABLE | Soft delete timestamp |

**Indexes:** `UNIQUE(service_visit_id)`, `INDEX(technician_id, submitted_at)`, `INDEX(resolution_outcome)`.

#### 32. `service_report_attachments`
Field evidence (before/during/after photos, test screenshots) attached to a service report.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Attachment ID |
| `service_report_id` | `BIGINT UNSIGNED` | FK -> `service_reports.id`, NOT NULL, `ON DELETE RESTRICT` | Parent service report |
| `uploaded_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE RESTRICT` | Uploading user |
| `stage` | `ENUM('before','during','after','test_result','other')` | NOT NULL, DEFAULT `'after'` | Work stage |
| `caption` | `VARCHAR(255)` | NULLABLE | Photo description |
| `disk` | `VARCHAR(30)` | NOT NULL, DEFAULT `'private'` | Storage disk |
| `file_path` | `VARCHAR(500)` | NOT NULL | Relative storage path |
| `original_name` | `VARCHAR(255)` | NOT NULL | Original filename |
| `mime_type` | `VARCHAR(100)` | NOT NULL | Validated MIME type |
| `file_size_bytes` | `BIGINT UNSIGNED` | NOT NULL | File size in bytes |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC upload timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(service_report_id, stage)`.

#### 33. `service_report_materials`
Hardware, cables, connectors, and consumables used during a service visit.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Material line ID |
| `service_report_id` | `BIGINT UNSIGNED` | FK -> `service_reports.id`, NOT NULL, `ON DELETE CASCADE` | Parent service report |
| `item_name` | `VARCHAR(150)` | NOT NULL | Material/part name (e.g., "Cat6 UTP Cable", "12V 2A PSU") |
| `item_code` | `VARCHAR(60)` | NULLABLE | Optional SKU/part code |
| `quantity` | `DECIMAL(10, 2)` | NOT NULL | Quantity consumed |
| `unit` | `VARCHAR(30)` | NOT NULL, DEFAULT `'pcs'` | Unit (`pcs`, `meters`, `box`, `set`) |
| `unit_cost` | `DECIMAL(12, 2)` | NULLABLE | Optional unit cost for internal/billing tracking |
| `is_billable` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Billable vs warranty/AMC covered |
| `notes` | `VARCHAR(255)` | NULLABLE | Line remarks |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(service_report_id)`.

#### 34. `asset_maintenance_histories`
Immutable equipment-level service log linking assets to visits, reports, and technicians.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | History entry ID |
| `customer_asset_id` | `BIGINT UNSIGNED` | FK -> `customer_assets.id`, NOT NULL, `ON DELETE RESTRICT` | Serviced asset |
| `service_visit_id` | `BIGINT UNSIGNED` | FK -> `service_visits.id`, NULLABLE, `ON DELETE RESTRICT` | Related service visit |
| `service_report_id` | `BIGINT UNSIGNED` | FK -> `service_reports.id`, NULLABLE, `ON DELETE RESTRICT` | Related service report |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Performing technician |
| `action_type` | `ENUM('installation','inspection','repair','replacement','firmware_update','preventive_maintenance','decommission')` | NOT NULL | Maintenance action |
| `summary` | `TEXT` | NOT NULL | Summary of work done on this asset |
| `asset_status_after` | `ENUM('active','faulty','under_repair','decommissioned')` | NOT NULL | Resulting asset state |
| `performed_at` | `TIMESTAMP` | NOT NULL | UTC timestamp when maintenance occurred |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC record creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(customer_asset_id, performed_at)`, `INDEX(service_visit_id)`, `INDEX(technician_id, performed_at)`.

---

### 2.6 Location Tracking

#### 35. `technician_location_sessions`
Represents a bounded GPS tracking session (duty shift or active visit travel) so every location update belongs to a valid session.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Session ID |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Tracked technician |
| `service_visit_id` | `BIGINT UNSIGNED` | FK -> `service_visits.id`, NULLABLE, `ON DELETE RESTRICT` | Optional visit context |
| `session_type` | `ENUM('shift','en_route','on_site')` | NOT NULL, DEFAULT `'shift'` | Session purpose |
| `status` | `ENUM('active','paused','ended','expired')` | NOT NULL, DEFAULT `'active'` | Session lifecycle state |
| `started_at` | `TIMESTAMP` | NOT NULL | UTC start timestamp |
| `ended_at` | `TIMESTAMP` | NULLABLE | UTC end timestamp |
| `start_latitude` | `DECIMAL(10, 7)` | NULLABLE | Starting latitude |
| `start_longitude` | `DECIMAL(10, 7)` | NULLABLE | Starting longitude |
| `end_latitude` | `DECIMAL(10, 7)` | NULLABLE | Ending latitude |
| `end_longitude` | `DECIMAL(10, 7)` | NULLABLE | Ending longitude |
| `device_platform` | `VARCHAR(30)` | NULLABLE | `android` / `ios` |
| `app_version` | `VARCHAR(30)` | NULLABLE | Flutter app build version |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(id, technician_id)` *(supports composite FK integrity from `technician_location_updates`)*, `INDEX(technician_id, status, started_at)`, `INDEX(service_visit_id, status)`.

#### 36. `technician_location_updates`
Time-series GPS breadcrumbs strictly associated with a valid `technician_location_sessions` record; timestamps stored in **UTC**.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Update ID |
| `location_session_id` | `BIGINT UNSIGNED` | FK -> `technician_location_sessions.id`, NOT NULL, `ON DELETE CASCADE` | Valid parent session |
| `technician_id` | `BIGINT UNSIGNED` | FK -> `technicians.id`, NOT NULL, `ON DELETE RESTRICT` | Technician reference |
| `latitude` | `DECIMAL(10, 7)` | NOT NULL | GPS latitude |
| `longitude` | `DECIMAL(10, 7)` | NOT NULL | GPS longitude |
| `accuracy_m` | `DECIMAL(8, 2)` | NULLABLE | Horizontal accuracy in meters |
| `speed_mps` | `DECIMAL(6, 2)` | NULLABLE | Speed in meters/second |
| `heading_deg` | `DECIMAL(5, 2)` | NULLABLE | Bearing (`0.00..360.00`) |
| `altitude_m` | `DECIMAL(7, 2)` | NULLABLE | Altitude in meters |
| `battery_percentage` | `TINYINT UNSIGNED` | NULLABLE | Device battery % (`0..100`) |
| `is_mocked` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Mock-GPS detection flag |
| `recorded_at` | `TIMESTAMP` | NOT NULL | Device GPS capture timestamp (UTC) |
| `created_at` | `TIMESTAMP` | NOT NULL | Server ingestion timestamp (UTC) |

**Indexes & Integrity:**
- `CONSTRAINT fk_loc_updates_session_tech FOREIGN KEY (location_session_id, technician_id) REFERENCES technician_location_sessions(id, technician_id)` *(guarantees the update's technician matches the session's technician)*
- `INDEX(location_session_id, recorded_at)`
- `INDEX(technician_id, recorded_at)`

---

### 2.7 Notification Management

#### 37. `notifications` *(Laravel Standard Notification Table)*
Single unified table for in-app notifications across Web and Flutter clients (no duplicate notification tables).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `CHAR(36)` | PK (UUID) | Notification UUID |
| `type` | `VARCHAR(255)` | NOT NULL | Notification class FQCN |
| `notifiable_type` | `VARCHAR(255)` | NOT NULL | `App\Models\User` |
| `notifiable_id` | `BIGINT UNSIGNED` | NOT NULL | `users.id` |
| `data` | `TEXT` / `JSON` | NOT NULL | Serialized payload (title, body, deep-link route, entity IDs) |
| `read_at` | `TIMESTAMP` | NULLABLE | UTC timestamp when marked read |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `INDEX(notifiable_type, notifiable_id)`, `INDEX(notifiable_id, read_at, created_at)`.

#### 38. `device_tokens`
FCM push registration tokens for Flutter Android/iOS devices.

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Token record ID |
| `user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NOT NULL, `ON DELETE CASCADE` | Owning user |
| `platform` | `ENUM('android','ios')` | NOT NULL | Mobile OS |
| `fcm_token` | `VARCHAR(512)` | NOT NULL | Firebase Cloud Messaging registration token |
| `token_hash` | `CHAR(64)` | NOT NULL | SHA-256 hash of `fcm_token` (avoids MySQL 191-char index truncation) |
| `device_identifier` | `VARCHAR(191)` | NULLABLE | App-level installation/device UUID |
| `device_name` | `VARCHAR(120)` | NULLABLE | Friendly device model name |
| `is_active` | `BOOLEAN` | NOT NULL, DEFAULT `1` | Token validity flag |
| `last_active_at` | `TIMESTAMP` | NULLABLE | UTC timestamp of last registration/refresh |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(user_id, token_hash)`, `INDEX(token_hash)`, `INDEX(user_id, is_active)`.

---

### 2.8 System Management

#### 39. `activity_logs`
System-wide operational and security audit log (user logins, deactivations, master-data changes, setting updates).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Log entry ID |
| `log_name` | `VARCHAR(60)` | NOT NULL, DEFAULT `'default'` | Log channel (`auth`, `dispatch`, `settings`, `admin`) |
| `event` | `VARCHAR(80)` | NOT NULL | Action verb (`created`, `updated`, `deactivated`, `login_failed`) |
| `description` | `VARCHAR(500)` | NOT NULL | Human-readable summary |
| `subject_type` | `VARCHAR(191)` | NULLABLE | Polymorphic affected model |
| `subject_id` | `BIGINT UNSIGNED` | NULLABLE | Affected record ID |
| `causer_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NULLABLE, `ON DELETE RESTRICT` | Acting user (`NULL` for system/cron/anonymous) |
| `properties` | `JSON` | NULLABLE | Before/after attribute diff & metadata |
| `ip_address` | `VARCHAR(45)` | NULLABLE | Client IPv4/IPv6 |
| `user_agent` | `VARCHAR(500)` | NULLABLE | Client User-Agent |
| `created_at` | `TIMESTAMP` | NOT NULL | UTC event timestamp |

**Indexes:** `INDEX(log_name, created_at)`, `INDEX(subject_type, subject_id)`, `INDEX(causer_id, created_at)`.

#### 40. `system_settings`
Key-value company configuration table (display timezone, business hours, SLA defaults, proposal limit configuration, company branding).

| Column | Type | Constraints / Default | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | PK, AI | Setting ID |
| `group` | `VARCHAR(60)` | NOT NULL, DEFAULT `'general'` | Logical group (`general`, `scheduling`, `tracking`, `notifications`) |
| `key` | `VARCHAR(120)` | UNIQUE, NOT NULL | Setting key (e.g., `display_timezone`, `max_appointment_proposals`, `location_retention_days`) |
| `value` | `TEXT` | NULLABLE | Stored setting value |
| `value_type` | `ENUM('string','integer','boolean','json','float')` | NOT NULL, DEFAULT `'string'` | Casting hint |
| `description` | `VARCHAR(255)` | NULLABLE | Admin UI helper text |
| `is_public` | `BOOLEAN` | NOT NULL, DEFAULT `0` | Safe to expose to mobile/portal config endpoints |
| `updated_by_user_id` | `BIGINT UNSIGNED` | FK -> `users.id`, NULLABLE, `ON DELETE RESTRICT` | Last admin who edited the setting |
| `created_at` | `TIMESTAMP` | NULLABLE | UTC creation timestamp |
| `updated_at` | `TIMESTAMP` | NULLABLE | UTC update timestamp |

**Indexes:** `UNIQUE(key)`, `INDEX(group)`.

---

## 3. Relationship & Business Rule Explanation

1. **Identity -> Role -> Domain Profile:**
   - Every row in `users` has a mandatory `primary_role_id` (`roles.id`) and synchronized Spatie RBAC bindings (`model_has_roles`).
   - Users with the customer role have a strict 1:1 `customers` record (`customers.user_id` UNIQUE); users with the technician role have a strict 1:1 `technicians` record (`technicians.user_id` UNIQUE) linked to `technician_positions`.
2. **Customer -> Worksites -> Contacts & Assets:**
   - `customers` (1) -> (N) `customer_worksites`.
   - `customer_worksites` (1) -> (N) `customer_contacts` and `customer_worksites` (1) -> (N) `customer_assets`.
   - Every worksite is anchored to a `districts` and `towns` hierarchy (`towns.district_id -> districts.id`), enabling direct alignment with `technician_service_areas`.
3. **Complaints -> Classification, Assignment, Scheduling & Audit:**
   - Each `complaints` row belongs to one `customers` and one `customer_worksites` (enforced via composite FK `(worksite_id, customer_id) -> customer_worksites(id, customer_id)`), plus `complaint_categories`, `complaint_service_types`, and `complaint_priorities`.
   - **Single Active Assignment:** `complaint_assignments` retains full reassignment history while the stored generated column `active_complaint_id` (`UNIQUE`) permits at most **one** `is_active = 1` row per complaint.
   - **Max 3 Appointment Proposals:** `complaint_appointment_proposals` stores `attempt_number` constrained by `CHECK (attempt_number BETWEEN 1 AND 3)` and `UNIQUE (complaint_id, attempt_number)`.
   - **Immutable Status Audit:** Every status change inserts a row into `complaint_status_histories`.
4. **Preventive Maintenance & Service Execution:**
   - `service_visits` unifies reactive complaint visits (`complaint_id` + optional `proposal_id`) and scheduled preventive visits (`pm_schedule_id -> preventive_maintenance_schedules.id`), maintaining full visit lifecycle timestamps and check-in/check-out GPS coordinates.
   - Every completed visit generates a `service_reports` record (with `technician_name_snapshot` and `ON DELETE RESTRICT` FKs), optional `service_report_attachments` and `service_report_materials`, and updates `asset_maintenance_histories` for serviced `customer_assets`.
5. **Session-Bound GPS Tracking:**
   - `technician_location_updates` requires a valid `location_session_id` referencing `technician_location_sessions` and enforces via composite FK `(location_session_id, technician_id)` that updates match the session owner.
   - All tracking timestamps (`recorded_at`, `created_at`, `started_at`, `ended_at`) are stored in **UTC** and formatted to **`Asia/Colombo`** for display.
6. **Account Deactivation & Report Preservation:**
   - Deactivating a user sets `users.is_active = 0`, records `users.deactivated_at`, and revokes active Sanctum tokens (`personal_access_tokens`). Because historical tables use `ON DELETE RESTRICT` and soft deletes, `service_reports`, `service_visits`, `complaints`, and `asset_maintenance_histories` remain permanently intact.

---

## 4. Schema Review (Missing Relationships & Redundancy Audit)

### 4.1 Missing Relationships Identified & Resolved
During design review, the following relationships—often overlooked when listing tables independently—were explicitly wired:
1. **`towns.district_id -> districts.id`:** Ensures towns belong strictly to their parent district.
2. **`customer_worksites.district_id` & `town_id`:** Connects customer sites to the geographic lookup tables so dispatchers can filter sites and match technicians by area.
3. **`technician_service_areas` -> `districts` & `towns`:** Completes the geographic bridge between technicians and worksites.
4. **`technicians.position_id -> technician_positions.id`:** Links each technician profile to their job grade/position.
5. **`complaint_service_types.category_id -> complaint_categories.id`:** Prevents invalid category/service-type combinations.
6. **`complaints.worksite_contact_id` & `complaints.asset_id`:** Allows a ticket to identify the specific site contact and faulty equipment item from the worksite's registry.
7. **`service_visits.proposal_id` & `service_visits.pm_schedule_id`:** Links an accepted appointment proposal or a recurring preventive maintenance schedule directly to the resulting field visit.
8. **`asset_maintenance_histories` -> `service_visits` & `service_reports` & `technicians`:** Connects equipment maintenance history directly to the field visit and technical report that performed the work.
9. **`technician_location_sessions.service_visit_id -> service_visits.id`:** Associates en-route/on-site tracking sessions with a specific visit when applicable.
10. **`users.primary_role_id -> roles.id`:** Enforces the "every user must have one primary role" invariant at the database level alongside Spatie's `model_has_roles`.

### 4.2 Redundancy & Overlap Review
1. **`users` vs `customers` / `technicians`:** Zero duplicate identity columns (name, email, phone, password stay exclusively on `users`; business/employee metadata lives on the profile tables).
2. **`customer_contacts`:** References `worksite_id` only—`customer_id` is intentionally omitted to avoid denormalized customer-worksite drift.
3. **`technicians` latest coordinates vs `technician_location_updates`:** Rather than adding an extra `technician_latest_locations` table, `last_latitude`, `last_longitude`, `last_location_accuracy_m`, and `last_location_at` sit directly on `technicians` for O(1) dispatch map queries while `technician_location_updates` stores the append-only session history.
4. **`complaint_attachments` vs `service_report_attachments`:** Intentionally kept distinct (as specified) because customer intake attachments and technician field-report attachments have separate workflows, retention policies, and stage metadata (`before`/`during`/`after`).
5. **`complaint_status_histories` vs `activity_logs`:** Non-redundant—`complaint_status_histories` is a structured state-machine ledger for SLA metrics and ticket timelines, whereas `activity_logs` is a cross-cutting security/admin audit log.
6. **`notifications`:** Uses Laravel's single standard `notifications` table—no separate custom notification history table was introduced.
7. **`service_visits` unified across Complaint & PM:** Using nullable `complaint_id` and `pm_schedule_id` on `service_visits` avoids creating a redundant `preventive_maintenance_visits` table.
