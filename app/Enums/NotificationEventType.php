<?php

namespace App\Enums;

enum NotificationEventType: string
{
    // Customer events
    case ComplaintSubmitted = 'complaint_submitted';
    case TechnicianAssigned = 'technician_assigned';
    case AppointmentProposed = 'appointment_proposed';
    case AppointmentRescheduled = 'appointment_rescheduled';
    case AppointmentConfirmed = 'appointment_confirmed';
    case TechnicianOnTheWay = 'technician_on_the_way';
    case TechnicianArrived = 'technician_arrived';
    case MaintenanceStarted = 'maintenance_started';
    case MaintenanceCompleted = 'maintenance_completed';
    case FurtherInspectionRequested = 'further_inspection_requested';

    // Technician events
    case NewComplaintAvailable = 'new_complaint_available';
    case ComplaintAssigned = 'complaint_assigned';
    case AppointmentAccepted = 'appointment_accepted';
    case AppointmentRejected = 'appointment_rejected';
    case AppointmentReschedulingRequested = 'appointment_rescheduling_requested';
    case JobCancelled = 'job_cancelled';
    case AdminMessage = 'admin_message';

    // Admin events
    case NewComplaint = 'new_complaint';
    case NewTechnicianRegistration = 'new_technician_registration';
    case TechnicianApprovalRequest = 'technician_approval_request';
    case UrgentComplaint = 'urgent_complaint';
    case AppointmentEscalation = 'appointment_escalation';
    case JobCompletion = 'job_completion';
    case CustomerFeedback = 'customer_feedback';
    case SlaBreach = 'sla_breach';

    // Shared updates
    case ComplaintComment = 'complaint_comment';
    case ComplaintStatusChanged = 'complaint_status_changed';
}
