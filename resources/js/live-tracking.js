import L from 'leaflet';

function createMarkerIcon(colorHex) {
    return L.divIcon({
        className: 'nw-live-marker',
        html: `<span style="display:block;width:16px;height:16px;border-radius:9999px;background:${colorHex};border:3px solid #ffffff;box-shadow:0 2px 6px rgba(15,23,42,0.4);"></span>`,
        iconSize: [16, 16],
        iconAnchor: [8, 8],
    });
}

function initAdminLiveMap() {
    const container = document.getElementById('admin-live-tracking-map');
    if (!container || container.dataset.initialized === 'true') return;
    container.dataset.initialized = 'true';

    const initialData = JSON.parse(container.dataset.initialTechnicians || '[]');

    const map = L.map(container).setView([7.8731, 80.7718], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(map);

    const markers = new Map();

    const renderPopupHtml = (tech) => `
        <div style="font-size:12px;line-height:1.4">
            <strong>${tech.name || tech.technician_name || 'Technician'}</strong> (${tech.employee_code || ''})<br/>
            Status: <strong>${tech.job_status_label || tech.duty_status_label || tech.job_status || 'Active'}</strong><br/>
            Complaint: ${tech.assigned_complaint_number || tech.complaint_number || 'Standby'}<br/>
            Updated: ${tech.last_updated_human || 'Just now'}
        </div>
    `;

    const upsertMarker = (tech) => {
        if (tech.latitude === null || tech.longitude === null || tech.latitude === undefined || tech.longitude === undefined) {
            return null;
        }

        const id = String(tech.technician_id ?? tech.id);
        const latLng = [Number(tech.latitude), Number(tech.longitude)];
        const color = tech.tracking_status === 'stale'
            ? '#d97706'
            : (tech.tracking_status === 'offline' ? '#64748b' : '#059669');
        const popupHtml = renderPopupHtml(tech);

        if (markers.has(id)) {
            const existing = markers.get(id);
            existing.setLatLng(latLng).setIcon(createMarkerIcon(color)).setPopupContent(popupHtml);
        } else {
            const marker = L.marker(latLng, { icon: createMarkerIcon(color) }).addTo(map).bindPopup(popupHtml);
            markers.set(id, marker);
        }

        return latLng;
    };

    const syncMarkers = (items) => {
        const bounds = [];
        const activeIds = new Set();

        items.forEach((tech) => {
            const latLng = upsertMarker(tech);
            if (!latLng) return;
            activeIds.add(String(tech.technician_id ?? tech.id));
            bounds.push(latLng);
        });

        markers.forEach((marker, id) => {
            if (!activeIds.has(id)) {
                map.removeLayer(marker);
                markers.delete(id);
            }
        });

        if (bounds.length > 0) {
            map.fitBounds(bounds, { padding: [32, 32], maxZoom: 14 });
        }
    };

    syncMarkers(initialData);

    let tableRefreshTimer = null;

    if (window.Echo && container.dataset.reverbBound !== 'true') {
        container.dataset.reverbBound = 'true';

        window.Echo.private('admin.technician-locations')
            .listen('.technician.location.updated', (payload) => {
                if (!document.getElementById('admin-live-tracking-map')) return;
                upsertMarker({
                    ...payload,
                    tracking_status: 'live',
                    last_updated_human: 'Just now',
                });

                if (tableRefreshTimer) clearTimeout(tableRefreshTimer);
                tableRefreshTimer = setTimeout(() => {
                    window.nwAjaxRefreshCurrentPage?.();
                }, 800);
            });
    }
}

function initCustomerLiveMap() {
    const container = document.getElementById('customer-live-tracking-map');
    if (!container || container.dataset.initialized === 'true') return;
    container.dataset.initialized = 'true';

    const pollUrl = container.dataset.pollUrl;
    const complaintId = container.dataset.complaintId;
    let map = null;
    let marker = null;

    const statusBadge = document.getElementById('customer-tracking-status-text');
    const coordsText = document.getElementById('customer-tracking-coords-text');

    const renderCoordinates = (latitude, longitude, statusLabel, updatedHuman) => {
        const latLng = [Number(latitude), Number(longitude)];
        if (!map) {
            map = L.map(container).setView(latLng, 14);
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '&copy; OpenStreetMap contributors',
                maxZoom: 19,
            }).addTo(map);
            marker = L.marker(latLng, { icon: createMarkerIcon('#2563eb') }).addTo(map);
        } else {
            marker.setLatLng(latLng);
            map.panTo(latLng);
        }

        if (statusBadge) {
            statusBadge.textContent = `Live Tracking Active (${statusLabel || 'Active'})`;
        }
        if (coordsText) {
            coordsText.textContent = `Updated: ${updatedHuman || 'Just now'} · Lat ${latLng[0].toFixed(5)}, Lng ${latLng[1].toFixed(5)}`;
        }
    };

    const renderState = (data) => {
        if (!data || !data.tracking_active || !data.location) {
            if (statusBadge) {
                statusBadge.textContent = data?.reason || 'Live tracking currently inactive.';
            }
            if (coordsText) {
                coordsText.textContent = 'Technician coordinates are only shared when On The Way or during an active approaching visit.';
            }
            return;
        }

        renderCoordinates(
            data.location.latitude,
            data.location.longitude,
            data.visit?.status_label || 'Active',
            data.location.last_updated_human,
        );
    };

    const fetchInitialState = async () => {
        if (!pollUrl) return;
        try {
            const response = await window.axios.get(pollUrl);
            renderState(response.data);
        } catch {
            // Keep UI clean on network interruption
        }
    };

    fetchInitialState();

    if (window.Echo && complaintId && container.dataset.reverbBound !== 'true') {
        container.dataset.reverbBound = 'true';

        window.Echo.private(`customer.complaint.${complaintId}`)
            .listen('.technician.location.updated', (payload) => {
                if (!document.getElementById('customer-live-tracking-map')) return;
                if (payload?.latitude === undefined || payload?.longitude === undefined) return;

                renderCoordinates(
                    payload.latitude,
                    payload.longitude,
                    payload.job_status || 'Live',
                    'Just now',
                );
            });
    }
}

window.initLiveTrackingMaps = () => {
    initAdminLiveMap();
    initCustomerLiveMap();
};

document.addEventListener('DOMContentLoaded', window.initLiveTrackingMaps);
