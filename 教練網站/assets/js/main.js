document.addEventListener('alpine:init', () => {
    Alpine.store('ui', {
        darkMode: true,
        toggleTheme() {
            this.darkMode = !this.darkMode;
        }
    });
});
