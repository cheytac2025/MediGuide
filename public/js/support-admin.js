(() => {
    const configNode = document.querySelector('[data-mg-support-admin-config]');

    if (!configNode) {
        return;
    }

    let config;

    try {
        config = JSON.parse(configNode.textContent || '{}');
    } catch (error) {
        return;
    }

    if (!config.shouldHeartbeat || !config.heartbeatUrl) {
        return;
    }

    const beat = async () => {
        try {
            await fetch(config.heartbeatUrl, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
        } catch (error) {
            // Ignore transient heartbeat failures.
        }
    };

    beat();
    window.setInterval(beat, Number(config.intervalMs) || 30000);
})();
