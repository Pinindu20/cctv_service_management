# CCTV & Network Service Management — REST API Documentation

**Base URL:** `/api/v1` (e.g. `https://your-domain.com/api/v1`)  
**Authentication:** Laravel Sanctum Personal Access Tokens (`Bearer`)  
**Time Zone:** Configured via `APP_TIMEZONE` (`Asia/Colombo` by default; timestamps formatted in ISO 8601)

---

## 1. Authentication & Security Instructions

All `/api/v1/*` requests run through `ForceJsonResponse` middleware so responses are always returned as `application/json`.

### Required Headers
```http
Accept: application/json
Content-Type: application/json
```

For protected routes:
```http
Authorization: Bearer <plain_text_sanctum_token>
```

### Role & Middleware Enforcement
1. **Authentication (`auth:sanctum`)**: Required for all private endpoints; returns `401 Unauthorized` when missing or invalid.
2. **Active Account (`active`)**: Deactivated users are immediately rejected and their tokens are revoked.
3. **Email Verification (`verified`)**: Required for Customer, Technician, and Admin operational routes.
4. **Role Guards (`role:customer`, `role:technician`, `role:admin`)**: Enforced on role-scoped prefixes.
5. **Approved Technician (`approved.technician`)**: Technicians whose `approval_status` is `pending`, `rejected`, or `suspended` cannot accept complaints, execute jobs, or stream GPS coordinates.
6. **Ownership Policies**: Customers may only read/act on their own worksites, complaints, proposals, tracking sessions, and reports. Technicians may only act on jobs assigned to them.

### Rate Limits
- `auth-login`: Login and password reset requests are throttled to protect credentials.
- `api-general`: Applied across authenticated endpoints.
- `location-tracking`: Applied to GPS session start/update/end calls.
- `media-upload`: Applied to complaint attachment & service visit photo uploads.

---

## 2. Standard Response, Pagination & Error Formats

### Success Response
```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

### Paginated Response
Pass `?page=1` to paginated endpoints (`GET /customer/worksites`, `GET /customer/complaints`, `GET /technician/complaints/available`, `GET /technician/complaints/assigned`, `GET /notifications`, etc.).
```json
{
  "success": true,
  "message": "OK",
  "data": [
    { "id": 1, "..." : "..." }
  ],
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 3,
    "path": "https://your-domain.com/api/v1/customer/complaints",
    "per_page": 15,
    "to": 15,
    "total": 42
  },
  "links": {
    "first": "https://your-domain.com/api/v1/customer/complaints?page=1",
    "last": "https://your-domain.com/api/v1/customer/complaints?page=3",
    "prev": null,
    "next": "https://your-domain.com/api/v1/customer/complaints?page=2"
  }
}
```

### Error Responses

#### `401 Unauthorized` (Unauthenticated)
```json
{
  "success": false,
  "message": "Unauthenticated.",
  "error_code": "UNAUTHENTICATED",
  "errors": []
}
```

#### `403 Forbidden` (Wrong Role / Ownership / Unapproved Technician)
```json
{
  "success": false,
  "message": "You are not authorized to perform this action.",
  "error_code": "FORBIDDEN",
  "errors": []
}
```

#### `404 Not Found`
```json
{
  "success": false,
  "message": "The requested resource was not found.",
  "error_code": "NOT_FOUND",
  "errors": []
}
```

#### `422 Unprocessable Entity` (Validation Error)
```json
{
  "success": false,
  "message": "The given data was invalid.",
  "error_code": "VALIDATION_ERROR",
  "errors": {
    "email": [
      "The email has already been taken."
    ]
  }
}
```

#### `422 / 409 Domain Error` (Business Rule Violation)
```json
{
  "success": false,
  "message": "Maximum of 3 appointment proposals reached. Escalated to Admin review.",
  "error_code": "MAX_PROPOSAL_ATTEMPTS_REACHED",
  "errors": []
}
```

#### `429 Too Many Requests`
```json
{
  "success": false,
  "message": "Too many requests. Please slow down.",
  "error_code": "RATE_LIMITED",
  "errors": []
}
```

#### `500 Internal Server Error` (Sanitized — Never Leaks Internals)
```json
{
  "success": false,
  "message": "An internal server error occurred. Please try again later.",
  "error_code": "INTERNAL_SERVER_ERROR",
  "errors": []
}
```

---

## 3. Public Health & Reference Lookups

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/health` | Service health status |
| `GET` | `/api/v1/districts` | Active Sri Lanka districts list |
| `GET` | `/api/v1/districts/{district}/towns` | Active towns belonging to a district |
| `GET` | `/api/v1/technician-positions` | Active technician positions |
| `GET` | `/api/v1/complaint-categories` | Active complaint categories |
| `GET` | `/api/v1/complaint-categories/{category}/service-types` | Service types under a category |
| `GET` | `/api/v1/complaint-priorities` | Priority tiers (`low`, `normal`, `high`, `urgent`) |

---

## 4. Authentication APIs

### `POST /api/v1/auth/register/customer`
Registers a new customer account, generates an immutable sequential `CUS-XXXXXX` code, sends verification notification, and returns a Bearer token.

**Request:**
```json
{
  "name": "Nimal Perera",
  "email": "nimal@example.com",
  "phone": "0771234567",
  "password": "Password123!",
  "password_confirmation": "Password123!",
  "device_name": "flutter-android"
}
```

**Response (`201 Created`):**
```json
{
  "success": true,
  "message": "Customer registered successfully. Please verify your email address.",
  "data": {
    "token": "1|SanctumPlainTextToken...",
    "token_type": "Bearer",
    "user": {
      "id": 10,
      "name": "Nimal Perera",
      "email": "nimal@example.com",
      "phone": "0771234567",
      "role": "customer",
      "role_label": "Customer",
      "is_active": true,
      "email_verified": false,
      "customer_profile": {
        "id": 4,
        "customer_code": "CUS-000004"
      }
    }
  }
}
```

### `POST /api/v1/auth/register/technician`
Submits a technician registration in `pending` approval status.

**Request:**
```json
{
  "name": "Ruwan Bandara",
  "email": "ruwan.tech@example.com",
  "nic": "199123456789",
  "phone": "0775554443",
  "address": "25 Peradeniya Rd, Kandy",
  "district_id": 2,
  "town_id": 5,
  "position_id": 1,
  "registration_number": "REG-9901",
  "password": "TechPass123!",
  "password_confirmation": "TechPass123!",
  "device_name": "flutter-ios"
}
```

**Response (`201 Created`):** Returns `{ token, token_type, user }` with `technician_profile.approval_status = "pending"`.

### `POST /api/v1/auth/login`
Authenticates by email or phone (`identifier`) and password.

**Request:**
```json
{
  "identifier": "nimal@example.com",
  "password": "Password123!",
  "device_name": "flutter-android"
}
```

**Response (`200 OK`):** Returns `{ token, token_type, user }`.

### `POST /api/v1/auth/logout` *(Auth Required)*
Revokes the current Bearer token. Returns `200 OK` with `data: null`.  
*(Also available: `POST /api/v1/auth/logout-all` to revoke all tokens.)*

### `GET /api/v1/auth/me` *(Auth Required)*
Returns the authenticated `UserResource` including loaded `customer_profile` or `technician_profile`.

### `POST /api/v1/auth/forgot-password`
**Request:** `{ "email": "nimal@example.com" }`  
**Response (`200 OK`):** `{ "success": true, "message": "We have emailed your password reset link.", "data": null }`

### `POST /api/v1/auth/reset-password`
**Request:**
```json
{
  "token": "reset-token-from-email",
  "email": "nimal@example.com",
  "password": "NewPassword123!",
  "password_confirmation": "NewPassword123!"
}
```

Additional Auth helpers:
- `PUT /api/v1/auth/password` — Change authenticated user password.
- `POST /api/v1/auth/email/verification-notification` — Resend verification email.

---

## 5. Customer APIs *(Authenticated + Verified + Role: `customer`)*

### `GET /api/v1/customer/dashboard`
Returns customer counts (`customer_code`, `total_worksites`, `total_contacts`, `total_complaints`, `open_complaints`, `upcoming_appointments`, `unread_notifications`, `pending_feedback_count`).

### `GET /api/v1/customer/profile` & `PUT /api/v1/customer/profile`
Retrieves or updates the customer's user and profile details (`name`, `email`, `phone`, `customer_type`, `company_name`, `billing_address`). Updating `email` resets verification status and sends a verification email.

### Worksite Management
| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/customer/worksites` | Paginated customer worksites |
| `POST` | `/api/v1/customer/worksites` | Create a worksite (`site_name`, `district_id`, `town_id`, `address_line_1`, optional `latitude`, `longitude`, `google_maps_link`, `contact_number`, `description`) |
| `GET` | `/api/v1/customer/worksites/{id}` | Single worksite details |
| `PUT` | `/api/v1/customer/worksites/{id}` | Update worksite |
| `DELETE` | `/api/v1/customer/worksites/{id}` | Delete worksite |

Also available:
- `GET|POST /api/v1/customer/worksites/{worksite}/contacts` and `PUT|DELETE` for site contacts.
- `GET /api/v1/worksites/{worksite}/assets` — Equipment assets installed at a worksite.

### Customer Complaints
- `GET /api/v1/customer/complaints` — Paginated complaints list (supports `?status=...`).
- `POST /api/v1/customer/complaints` — Submit a complaint (`multipart/form-data` if uploading up to 5 files under `attachments[]`, max 10MB each; `jpg,jpeg,png,webp,pdf,mp4,mov`).

**Create Complaint Request (`POST /api/v1/customer/complaints`):**
> `description` is optional. `priority_id` is optional and defaults to `Normal` (`sla_resolution_hours: 48`). Mobile clients should call `GET /api/v1/complaint-priorities` and pre-select the entry with `is_default: true`.
```json
{
  "worksite_id": 1,
  "category_id": 1,
  "service_type_id": 2,
  "priority_id": 2,
  "asset_id": 5,
  "title": "DVR No Video Signal on Channel 4",
  "description": "Camera 4 shows black screen after yesterday's power surge.",
  "source_channel": "flutter_app"
}
```
Returns `201 Created` with full `ComplaintResource` and sequential `CMP-XXXXXX` complaint number.

- `GET /api/v1/customer/complaints/{id}` — Full complaint details (`ComplaintResource`), attachments, proposals, visits, status history, comments, feedback.

### `POST /api/v1/customer/complaints/{id}/appointment-response`
Customer accepts or rejects/requests reschedule for the active pending appointment proposal (up to 3 technician attempts; 3rd rejection escalates complaint to `admin_review_required`).

**Request (Accept):**
```json
{
  "action": "accept",
  "proposal_id": 12
}
```

**Request (Reject / Request Reschedule):**
```json
{
  "action": "reject",
  "proposal_id": 12,
  "rejection_reason": "Branch security unavailable until afternoon."
}
```
*(Direct proposal endpoints `POST /api/v1/customer/proposals/{proposal}/accept` and `POST /api/v1/customer/proposals/{proposal}/reject` are also supported.)*

### `POST /api/v1/customer/complaints/{id}/completion-confirmation`
After technician submits the service report (`completed_awaiting_confirmation`), customer confirms completion or requests further inspection.

**Request (Confirm):**
```json
{
  "action": "confirm"
}
```

**Request (Request Further Inspection):**
```json
{
  "action": "request_inspection",
  "reason": "Night vision IR still flickers after replacement."
}
```
*(Dedicated endpoints `POST /confirm-completion`, `POST /request-inspection`, `POST /cancel`, `POST /reopen` also remain active.)*

### `POST /api/v1/customer/complaints/{id}/feedback`
Submits rating (1–5) once complaint is `completed`, `resolved`, or `closed`.

**Request:**
```json
{
  "rating": 5,
  "technician_rating": 5,
  "service_quality_rating": 5,
  "punctuality_rating": 4,
  "comments": "Fast and clean installation."
}
```

### Customer Billing *(Invoices, Quotations & Existing Payments)*

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/customer/billing` | Full billing screen payload (`currency`, `summary` with `total_invoice_amount`, `total_paid_amount`, `total_remaining_amount`, `most_recent_payment`, `existing_outstanding`, plus separated `invoices`, `quotations`, and `existing_payments` arrays) |
| `GET` | `/api/v1/customer/billing/invoices` | Paginated invoices list (`?search=&payment_status=&age_range=&date_from=&date_to=&per_page=`) |
| `GET` | `/api/v1/customer/billing/invoices/{invoice}/pdf` | Download invoice PDF (service report or direct billing; owning customer only) |
| `GET` | `/api/v1/customer/billing/quotations` | Paginated quotations list combining service report and direct billing quotations (`?search=&status=quoted|invoiced&source=service_report|direct_billing&page=&per_page=`) |
| `GET` | `/api/v1/customer/billing/quotations/service-reports/{report}/pdf` | Download service report quotation PDF (owning customer only) |
| `GET` | `/api/v1/customer/billing/quotations/direct/{document}/pdf` | Download direct billing quotation PDF (owning customer only) |
| `GET` | `/api/v1/customer/billing/payments` | Paginated existing payments list (`?search=&payment_type=invoice|existing_outstanding&date_from=&date_to=&per_page=`) with `existing_outstanding` and `most_recent_payment` in `meta` |

---

## 6. Technician APIs *(Authenticated + Verified + Role: `technician`)*

> **Note:** `GET|PUT /technician/profile` and `/technician/availability*` are accessible before approval; operational dispatch, job execution, and location APIs require `approved.technician`.

### `GET /api/v1/technician/dashboard` *(Approved)*
Returns `technician` (`TechnicianResource`), real DB `metrics` (`assigned_complaints`, `active_assigned_complaints`, `available_complaints`, `completed_jobs`, `upcoming_jobs_count`, `unread_notifications`, `average_rating`), `tracking_status`, and `upcoming_jobs`.

### `GET /api/v1/technician/profile` & `PUT /api/v1/technician/profile`
Retrieves or updates technician `name`, `email`, `phone`, `address`, `district_id`, `town_id`, and `registration_number`.

### `GET /api/v1/technician/availability`
Returns technician weekly working schedule (`available_days`, `start_time`, `end_time`), leave / unavailable days, and special availability entries.  
*(Writable availability endpoints: `PUT /availability/weekly`, `POST /availability/leaves`, `PATCH /availability/leaves/{leave}/cancel`, `POST /availability/special`, `DELETE /availability/special/{special}`.)*

### `GET /api/v1/technician/complaints/available` *(Approved)*
Paginated open complaints eligible for technician self-acceptance (`?area_only=1` filters to technician service areas).

### `GET /api/v1/technician/complaints/assigned` *(Approved)*
Paginated complaints currently assigned to this technician (supports `?status=...`).

### `POST /api/v1/technician/complaints/{id}/accept` *(Approved)*
Atomically accepts an open unassigned complaint (`409` / `422` if already accepted or technician unapproved).

### `POST /api/v1/technician/complaints/{id}/appointment-proposals` *(Approved)*
Proposes an appointment slot (respecting working hours, leaves, overlaps, and maximum 3 attempts).

**Request:**
```json
{
  "appointment_date": "2026-12-01",
  "start_time": "10:00",
  "end_time": "12:00",
  "estimated_duration_minutes": 120,
  "work_plan": "Test PoE switch port and replace faulty BNC connector.",
  "additional_notes": "Customer requested morning slot."
}
```

### Job Execution Lifecycle *(Approved, Assigned Technician)*
- `POST /api/v1/technician/jobs/{visitId}/on-the-way` — Transition scheduled visit to `en_route` and notify customer.
- `POST /api/v1/technician/jobs/{visitId}/arrived` — Optional `{ "latitude": 6.9271, "longitude": 79.8612 }`.
- `POST /api/v1/technician/jobs/{visitId}/start` — Marks visit `in_progress` and updates complaint status.
- `POST /api/v1/technician/jobs/{visitId}/complete` — Submits service report (`work_performed`, `resolution_outcome`, optional `diagnosis`, `replaced_equipment`, `materials[]`, `before_photos[]`, `after_photos[]`, `customer_signature`) and automatically terminates active job tracking sessions.

*(Additional visit utilities: `GET /visits/{visit}`, `POST /visits/{visit}/progress`, `POST /visits/{visit}/photos`, `POST /visits/{visit}/materials`, and `GET /reports/{report}`, `GET /reports/{report}/pdf`.)*

---

## 7. Live Location Tracking APIs

### `POST /api/v1/technician/location/start-session` *(Approved Technician)*
Starts a live GPS tracking session (`shift`, `en_route`, or `on_site`).

**Request:**
```json
{
  "service_visit_id": 8,
  "session_type": "en_route",
  "latitude": 6.9271,
  "longitude": 79.8612,
  "accuracy_m": 12.5,
  "device_platform": "android",
  "app_version": "1.2.0"
}
```

### `POST /api/v1/technician/location/update` *(Approved Technician)*
Records a single coordinate or offline batch (`points[]`, max 50 points). Rejects mocked coordinates when `is_mocked: true`.

**Request:**
```json
{
  "location_session_id": 14,
  "latitude": 6.9310,
  "longitude": 79.8550,
  "accuracy_m": 8.0,
  "speed_mps": 9.4,
  "heading_deg": 180.0,
  "battery_percentage": 84
}
```

### `POST /api/v1/technician/location/end-session` *(Approved Technician)*
Ends the specified `location_session_id` or the technician's current active tracking session.

**Request (Optional):**
```json
{
  "location_session_id": 14,
  "latitude": 6.9344,
  "longitude": 79.8428
}
```

### `GET /api/v1/admin/technicians/live-locations` *(Admin Only)*
Returns live & recent technician coordinates, current complaint, job status, staleness flag, and counts (`?filter=all|on_duty|en_route|working|stale&search=...`).

### `GET /api/v1/customer/complaints/{id}/technician-location` *(Owning Customer Only)*
Strictly scoped to the customer's own confirmed complaint while a technician is `en_route`, `arrived`, or `in_progress`. Returns `tracking_active: false` otherwise without leaking coordinates.

---

## 8. Notification & Push Device Token APIs

| Method | Endpoint | Description |
| :--- | :--- | :--- |
| `GET` | `/api/v1/notifications` | Paginated notification history (`?unread_only=1` optional) |
| `GET` | `/api/v1/notifications/unread-count` | Unread badge count |
| `POST` | `/api/v1/notifications/{id}/read` | Mark single notification as read (`PATCH` also supported) |
| `POST` | `/api/v1/notifications/read-all` | Mark all unread notifications as read |
| `POST` | `/api/v1/devices/register` | Register/refresh FCM token (`token`, `platform`: `android\|ios\|web`, optional `device_id`, `device_name`, `app_version`) |
| `DELETE` | `/api/v1/devices/unregister` | Remove registered device token (`{ "token": "..." }` or `/api/v1/notifications/devices/{tokenId}`) |

**Register Device Request (`POST /api/v1/devices/register`):**
```json
{
  "token": "fcm-device-registration-token-string",
  "platform": "android",
  "device_id": "pixel-8-pro",
  "device_name": "Ruwan Phone",
  "app_version": "1.0.0"
}
```

---

## 9. Admin Analytics API *(Admin Only)*

- `GET /api/v1/admin/analytics` — Supports query filters `date_from`, `date_to`, `customer_id`, `technician_id`, `district_id`, `town_id`, `category_id`, `priority_id`, and `status`, returning summary KPIs, trend chart datasets, and paginated customer/technician/worksite/equipment analytics.
