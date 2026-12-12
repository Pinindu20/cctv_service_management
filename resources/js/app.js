import './bootstrap';
import './dashboard-charts';
import './map-picker';
import './live-tracking';
import './searchable-select';
import './notifications-live';
import './realtime-sync';
import './ajax-actions';
import { createIcons, icons } from 'lucide';

const renderLucideIcons = () => {
    createIcons({ icons });
};

window.renderLucideIcons = renderLucideIcons;

document.addEventListener('DOMContentLoaded', renderLucideIcons);
document.addEventListener('livewire:navigated', renderLucideIcons);

document.addEventListener('livewire:init', () => {
    if (window.Livewire?.hook) {
        window.Livewire.hook('morph.updated', () => {
            requestAnimationFrame(renderLucideIcons);
        });
    }
});
