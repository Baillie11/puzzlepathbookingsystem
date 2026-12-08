(() => {
    const region = document.getElementById('puzzlepath-live-progress');
    if (!region) return;
    const status = document.getElementById('puzzlepath-live-progress-status');
    let previous = region.innerHTML;
    let refreshing = false;

    async function refresh() {
        if (document.hidden || refreshing || region.contains(document.activeElement)) return;
        refreshing = true;
        try {
            const response = await fetch(region.dataset.url, {cache: 'no-store'});
            if (!response.ok) throw new Error('Progress request failed');
            const result = await response.json();
            if (!result.success || typeof result.data !== 'string') throw new Error('Invalid progress response');
            if (result.data !== previous && !region.contains(document.activeElement)) {
                region.innerHTML = result.data;
                previous = result.data;
            }
            status.textContent = '';
        } catch {
            status.textContent = 'Live progress could not refresh. Retrying automatically.';
        } finally {
            refreshing = false;
        }
    }

    window.setInterval(refresh, 10000);
    document.addEventListener('visibilitychange', refresh);
})();
