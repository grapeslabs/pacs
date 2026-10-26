import { createApp } from 'vue';
import TerminalApp from './Components/Terminal/App.vue';

document.addEventListener('DOMContentLoaded', () => {
    const container = document.getElementById('guest-terminal');

    if (!container) return;

    createApp(TerminalApp).mount('#guest-terminal');
});
