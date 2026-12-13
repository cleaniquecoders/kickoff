import './bootstrap';
import tippy from 'tippy.js';
import 'tippy.js/dist/tippy.css';
import { registerNav } from './nav';

tippy('[data-tippy-content]');

// Tooltips on elements rendered after wire:navigate (skip already-initialized ones)
document.addEventListener('livewire:navigated', () => {
    tippy(Array.from(document.querySelectorAll('[data-tippy-content]')).filter((el) => !el._tippy));
});

document.addEventListener('alpine:init', () => {
    registerNav(Alpine);
});
