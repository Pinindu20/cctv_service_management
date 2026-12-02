import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

delete L.Icon.Default.prototype._getIconUrl;
L.Icon.Default.mergeOptions({
    iconRetinaUrl: markerIcon2x,
    iconUrl: markerIcon,
    shadowUrl: markerShadow,
});

window.initWorksiteMapPickers = function initWorksiteMapPickers() {
    document.querySelectorAll('[data-map-picker]').forEach((container) => {
        if (container.dataset.initialized === 'true') {
            return;
        }
        container.dataset.initialized = 'true';

        const latInput = document.getElementById(container.dataset.latInput);
        const lngInput = document.getElementById(container.dataset.lngInput);
        const addrInput = document.getElementById(container.dataset.addrInput);
        const mapsLinkInput = document.getElementById(container.dataset.mapsLinkInput);
        const searchInput = document.getElementById(container.dataset.searchInput);
        const searchBtn = document.getElementById(container.dataset.searchBtn);
        const resultsBox = document.getElementById(container.dataset.resultsBox);
        const locateBtn = document.getElementById(container.dataset.locateBtn);
        const statusEl = document.getElementById(container.dataset.statusEl);

        const defaultLat = parseFloat(latInput?.value || '6.9270790') || 6.9270790;
        const defaultLng = parseFloat(lngInput?.value || '79.8612440') || 79.8612440;
        const hasInitial = Boolean(latInput?.value && lngInput?.value);

        const map = L.map(container).setView([defaultLat, defaultLng], hasInitial ? 15 : 11);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors',
        }).addTo(map);

        let marker = null;

        const setStatus = (text) => {
            if (statusEl) statusEl.textContent = text;
        };

        const updateFields = (lat, lng, fetchAddress = true) => {
            const fixedLat = Number(lat).toFixed(7);
            const fixedLng = Number(lng).toFixed(7);

            if (latInput) latInput.value = fixedLat;
            if (lngInput) lngInput.value = fixedLng;
            if (mapsLinkInput) {
                mapsLinkInput.value = `https://www.google.com/maps/search/?api=1&query=${fixedLat},${fixedLng}`;
            }

            if (fetchAddress) {
                setStatus('Resolving street address...');
                fetch(`/geo/reverse?latitude=${encodeURIComponent(fixedLat)}&longitude=${encodeURIComponent(fixedLng)}`, {
                    headers: { Accept: 'application/json' },
                })
                    .then((res) => res.json())
                    .then((payload) => {
                        const address = payload?.data?.address;
                        if (address && addrInput) {
                            addrInput.value = address;
                        }
                        setStatus(address ? 'Location & address updated.' : 'Coordinates updated.');
                    })
                    .catch(() => setStatus('Coordinates updated.'));
            }
        };

        const placeMarker = (lat, lng, fetchAddress = true) => {
            if (!marker) {
                marker = L.marker([lat, lng], { draggable: true }).addTo(map);
                marker.on('dragend', () => {
                    const pos = marker.getLatLng();
                    updateFields(pos.lat, pos.lng, true);
                });
            } else {
                marker.setLatLng([lat, lng]);
            }

            map.setView([lat, lng], Math.max(map.getZoom(), 15));
            updateFields(lat, lng, fetchAddress);
        };

        if (hasInitial) {
            placeMarker(defaultLat, defaultLng, false);
        }

        map.on('click', (e) => {
            placeMarker(e.latlng.lat, e.latlng.lng, true);
        });

        if (searchBtn && searchInput && resultsBox) {
            const runSearch = () => {
                const q = searchInput.value.trim();
                if (q.length < 2) return;

                setStatus('Searching locations...');
                fetch(`/geo/search?q=${encodeURIComponent(q)}`, {
                    headers: { Accept: 'application/json' },
                })
                    .then((res) => res.json())
                    .then((payload) => {
                        const items = payload?.data ?? [];
                        resultsBox.innerHTML = '';

                        if (!items.length) {
                            resultsBox.classList.add('hidden');
                            setStatus('No matching locations found.');
                            return;
                        }

                        resultsBox.classList.remove('hidden');
                        items.forEach((item) => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className = 'w-full text-left px-3 py-2 text-xs text-slate-700 hover:bg-brand-50 border-b last:border-b-0 border-slate-100 cursor-pointer';
                            btn.textContent = item.display_name;
                            btn.addEventListener('click', () => {
                                placeMarker(item.latitude, item.longitude, false);
                                if (addrInput) addrInput.value = item.display_name;
                                resultsBox.classList.add('hidden');
                                setStatus('Selected location applied.');
                            });
                            resultsBox.appendChild(btn);
                        });
                        setStatus('Select a search result or click directly on the map.');
                    })
                    .catch(() => setStatus('Search unavailable; click on the map to pin location.'));
            };

            searchBtn.addEventListener('click', runSearch);
            searchInput.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    runSearch();
                }
            });
        }

        if (locateBtn && navigator.geolocation) {
            locateBtn.addEventListener('click', () => {
                setStatus('Requesting device GPS...');
                navigator.geolocation.getCurrentPosition(
                    (pos) => placeMarker(pos.coords.latitude, pos.coords.longitude, true),
                    () => setStatus('Unable to read device GPS; please click on the map.')
                );
            });
        }

        setTimeout(() => map.invalidateSize(), 200);
    });
};

document.addEventListener('DOMContentLoaded', window.initWorksiteMapPickers);
document.addEventListener('livewire:navigated', window.initWorksiteMapPickers);
