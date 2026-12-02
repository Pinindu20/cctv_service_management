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

    const feedUrl = container.dataset.feedUrl;
    const pollSeconds = Number(container.dataset.pollSeconds || 15);
    const initialData = JSON.parse(container.dataset.initialTechnicians || '[]');

    const map = L.map(container).setView([7.8731, 80.7718], 8);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors',
        maxZoom: 19,
    }).addTo(map);

    const markers = new Map();

    const syncMarkers = (items) => {
        const bounds = [];
        const activeIds = new Set();

        items.forEach((tech) => {
            if (tech.latitude === null || tech.longitude === null) return;
            activeIds.add(String(tech.id));
            const latLng = [Number(tech.latitude), Number(tech.longitude)];
            bounds.push(latLng);

            const color = tech.tracking_status === 'live'
                ? '#059669'
                : (tech.tracking_status === 'stale' ? '#d97706' : '#64748b');

            const popupHtml = `
                <div style="font-size:12px;line-height:1.4">
                    <strong>${tech.name || 'Technician'}</strong> (${tech.employee_code})<br/>
                    Status: <strong>${tech.job_status_label || tech.duty_status_label}</strong><br/>
                    Complaint: ${tech.assigned_complaint_number || 'Standby'}<br/>
                    Updated: ${tech.last_updated_human}
                </div>
            `;

            if (markers.has(String(tech.id))) {
                const existing = markers.get(String(tech.id));
                existing.setLatLng(latLng).setIcon(createMarkerIcon(color)).setPopupContent(popupHtml);
            } else {
                const marker = L.marker(latLng, { icon: createMarkerIcon(color) }).addTo(map).bindPopup(popupHtml);
                markers.set(String(tech.id), marker);
            }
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

    const pollFeed = async () => {
        try {
            const response = await window.axios.get(feedUrl);
            if (response?.data?.technicians) {
                syncMarkers(response.data.technicians);
            }
        } catch (e) {
            // Silent fallback retry on next interval
        }
    };

    setInterval(pollFeed, Math.max(5, pollSeconds) * 1000);
}

function initCustomerLiveMap() {
    const container = document.getElementById('customer-live-tracking-map');
    if (!container || container.dataset.initialized === 'true') return;
    container.dataset.initialized = 'true';

    const pollUrl = container.dataset.pollUrl;
    const pollSeconds = Number(container.dataset.pollSeconds || 15);
    let map = null;
    let marker = null;

    const statusBadge = document.getElementById('customer-tracking-status-text');
    const coordsText = document.getElementById('customer-tracking-coords-text');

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

        const latLng = [Number(data.location.latitude), Number(data.location.longitude)];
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
            statusBadge.textContent = `Live Tracking Active (${data.visit?.status_label || 'Active'})`;
        }
        if (coordsText) {
            coordsText.textContent = `Updated: ${data.location.last_updated_human} · Lat ${latLng[0].toFixed(5)}, Lng ${latLng[1].toFixed(5)}`;
        }
    };

    const poll = async () => {
        try {
            const response = await window.axios.get(pollUrl);
            renderState(response.data);
        } catch (e) {
            // Keep UI clean on network interruption
        }
    };

    poll();
    setInterval(poll, Math.max(5, pollSeconds) * 1000);
}

window.initLiveTrackingMaps = () => {
    initAdminLiveMap();
    initCustomerLiveMap();
};

document.addEventListener('DOMContentLoaded', window.initLiveTrackingMaps);
