# Entity Relationship Diagram — CCTV & Network Service Management System

> **Database Engine:** MySQL 8.0+ (`utf8mb4_unicode_ci`)  
> **Storage Timezone:** UTC (`+00:00`) across all `TIMESTAMP` / `DATETIME` fields  
> **Display Timezone:** `Asia/Colombo` (`UTC+05:30`) at presentation / API Resource layer  
> **Coordinate Precision:** `DECIMAL(10, 7)` for latitude and longitude

---

## Complete Mermaid ER Diagram

```mermaid
erDiagram
    %% =========================================================
    %% 1. AUTHENTICATION & AUTHORIZATION (Spatie + Sanctum)
    %% =========================================================
    roles ||--o{ users : "primary_role_id"
    roles ||--o{ role_has_permissions : "grants"
    permissions ||--o{ role_has_permissions : "assigned_to"
    roles ||--o{ model_has_roles : "assigned_via"
    permissions ||--o{ model_has_permissions : "direct_grant"
    users ||--o{ model_has_roles : "has_roles"
    users ||--o{ model_has_permissions : "has_permissions"
    users ||--o{ personal_access_tokens : "sanctum_tokens"

    %% =========================================================
    %% 2. USER PROFILES & GEOGRAPHY
    %% =========================================================
    users ||--o| customers : "1:1_customer_profile"
    users ||--o| technicians : "1:1_technician_profile"
    technician_positions ||--o{ technicians : "holds_position"

    districts ||--o{ towns : "contains"
    districts ||--o{ customer_worksites : "located_in_district"
    towns ||--o{ customer_worksites : "located_in_town"

    %% =========================================================
    %% 3. CUSTOMER MANAGEMENT
    %% =========================================================
    customers ||--o{ customer_worksites : "owns"
    customer_worksites ||--o{ customer_contacts : "has_contacts"
    customer_worksites ||--o{ customer_assets : "houses_assets"

    %% =========================================================
    %% 4. TECHNICIAN MANAGEMENT
    %% =========================================================
    technicians ||--o{ technician_availabilities : "weekly_schedule"
    technicians ||--o{ technician_leaves : "leave_records"
    technicians ||--o{ technician_service_areas : "covers_areas"
    districts ||--o{ technician_service_areas : "service_district"
    towns ||--o{ technician_service_areas : "optional_service_town"

    %% =========================================================
    %% 5. COMPLAINT MANAGEMENT
    %% =========================================================
    complaint_categories ||--o{ complaint_service_types : "groups"
    complaint_categories ||--o{ complaints : "categorizes"
    complaint_service_types ||--o{ complaints : "specifies_service"
    complaint_priorities ||--o{ complaints : "prioritizes"

    customers ||--o{ complaints : "submits"
    customer_worksites ||--o{ complaints : "site_of"
    customer_contacts ||--o{ complaints : "site_contact"
    customer_assets ||--o{ complaints : "affected_asset"
    users ||--o{ complaints : "reported_by"

    complaints ||--o{ complaint_attachments : "evidence_files"
    users ||--o{ complaint_attachments : "uploaded_by"

    complaints ||--o{ complaint_assignments : "assignment_history"
    technicians ||--o{ complaint_assignments : "assigned_to"
    users ||--o{ complaint_assignments : "assigned_by"

    complaints ||--o{ complaint_appointment_proposals : "max_3_proposals"
    technicians ||--o{ complaint_appointment_proposals : "proposed_for"
    users ||--o{ complaint_appointment_proposals : "proposed_by"

    complaints ||--o{ complaint_status_histories : "status_audit"
    users ||--o{ complaint_status_histories : "changed_by"

    complaints ||--o{ complaint_comments : "discussion"
    users ||--o{ complaint_comments : "authored_by"

    complaints ||--o| complaint_feedback : "customer_rating"
    customers ||--o{ complaint_feedback : "submitted_by"

    %% =========================================================
    %% 6. MAINTENANCE & SERVICE EXECUTION
    %% =========================================================
    customer_worksites ||--o{ preventive_maintenance_schedules : "pm_site"
    customer_assets ||--o{ preventive_maintenance_schedules : "optional_pm_asset"
    complaint_service_types ||--o{ preventive_maintenance_schedules : "pm_service_type"
    technicians ||--o{ preventive_maintenance_schedules : "preferred_tech"

    complaints ||--o{ service_visits : "remediation_visits"
    complaint_appointment_proposals ||--o| service_visits : "scheduled_from_proposal"
    preventive_maintenance_schedules ||--o{ service_visits : "pm_visits"
    customer_worksites ||--o{ service_visits : "visit_site"
    technicians ||--o{ service_visits : "executed_by"

    service_visits ||--o| service_reports : "field_report"
    technicians ||--o{ service_reports : "prepared_by"
    service_reports ||--o{ service_report_attachments : "report_photos"
    service_reports ||--o{ service_report_materials : "parts_consumed"

    customer_assets ||--o{ asset_maintenance_histories : "asset_lifecycle"
    service_visits ||--o{ asset_maintenance_histories : "visit_ref"
    service_reports ||--o{ asset_maintenance_histories : "report_ref"
    technicians ||--o{ asset_maintenance_histories : "serviced_by"

    %% =========================================================
    %% 7. LIVE LOCATION TRACKING
    %% =========================================================
    technicians ||--o{ technician_location_sessions : "tracking_sessions"
    service_visits ||--o{ technician_location_sessions : "optional_visit_context"
    technician_location_sessions ||--o{ technician_location_updates : "gps_breadcrumbs"
    technicians ||--o{ technician_location_updates : "emitted_by"

    %% =========================================================
    %% 8. NOTIFICATIONS & SYSTEM MANAGEMENT
    %% =========================================================
    users ||--o{ notifications : "receives"
    users ||--o{ device_tokens : "fcm_devices"
    users ||--o{ activity_logs : "performs_actions"
    users ||--o{ system_settings : "updated_by"
```

---

## Domain Grouping Summary

| Domain | Tables |
| :--- | :--- |
| **Authentication & Authorization** | `users`, `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, `personal_access_tokens` |
| **Customer Management** | `customers`, `customer_worksites`, `customer_contacts`, `districts`, `towns` |
| **Technician Management** | `technicians`, `technician_positions`, `technician_availabilities`, `technician_leaves`, `technician_service_areas` |
| **Complaint Management** | `complaints`, `complaint_categories`, `complaint_service_types`, `complaint_priorities`, `complaint_attachments`, `complaint_assignments`, `complaint_appointment_proposals`, `complaint_status_histories`, `complaint_comments`, `complaint_feedback` |
| **Maintenance Management** | `customer_assets`, `asset_maintenance_histories`, `service_visits`, `service_reports`, `service_report_attachments`, `service_report_materials` |
| **Location Tracking** | `technician_location_sessions`, `technician_location_updates` |
| **Notification Management** | `notifications`, `device_tokens` |
| **System Management** | `activity_logs`, `system_settings`, `preventive_maintenance_schedules` |

> For full column definitions, data types, foreign keys, constraints, indexes, and schema review notes, see [DATABASE_DESIGN.md](../DATABASE_DESIGN.md).
