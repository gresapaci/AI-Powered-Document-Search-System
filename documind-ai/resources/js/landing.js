import { createApp } from 'vue';
import FeedbackHost from './components/feedback/FeedbackHost.vue';

// Landing page entry. Deliberately does NOT import the application's
// stylesheets, so nothing here can leak into login, register or dashboard.
import '../css/landing.css';
import '../css/feedback.css';

const root = document.documentElement;
const THEME_KEY = 'documind-theme';

/* ---- Theme toggle (same storage key as the app) ---- */
const themeButton = document.getElementById('lp-theme');

function syncThemeButton() {
    const dark = root.dataset.theme === 'dark';
    themeButton?.setAttribute(
        'aria-label',
        dark ? 'Switch to light mode' : 'Switch to dark mode'
    );
}

themeButton?.addEventListener('click', () => {
    const next = root.dataset.theme === 'dark' ? 'light' : 'dark';

    root.dataset.theme = next;
    root.style.colorScheme = next;

    try {
        localStorage.setItem(THEME_KEY, next);
    } catch {}

    syncThemeButton();
});

syncThemeButton();

/* ---- Mobile menu ---- */
const burger = document.getElementById('lp-burger');
const nav = document.querySelector('.lp-nav');

function setMenu(open) {
    nav?.classList.toggle('lp-nav-open', open);
    burger?.setAttribute('aria-expanded', String(open));
    burger?.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
}

burger?.addEventListener('click', () =>
    setMenu(!nav.classList.contains('lp-nav-open'))
);

document.querySelectorAll('#lp-menu a').forEach(link =>
    link.addEventListener('click', () => setMenu(false))
);

document.addEventListener('keydown', event => {
    if (event.key === 'Escape') setMenu(false);
});

/* ---- Feedback modal ---- */
const host = document.createElement('div');
document.body.appendChild(host);
createApp(FeedbackHost).mount(host);
