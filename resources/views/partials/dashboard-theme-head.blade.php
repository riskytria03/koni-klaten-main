<script>
    try {
        document.documentElement.dataset.dashboardTheme = localStorage.getItem('koni-dashboard-theme') === 'dark' ? 'dark' : 'light';
    } catch (error) {
        console.warn('Preferensi tema tidak dapat dibaca.', error);
    }
</script>
