(() => {
    const root = document.querySelector('[data-mg-support-chat]');
    const configNode = document.querySelector('[data-mg-support-config]');

    if (!root || !configNode) {
        return;
    }

    let config;

    try {
        config = JSON.parse(configNode.textContent || '{}');
    } catch (error) {
        return;
    }

    const log = root.querySelector('[data-mg-support-log]');
    const form = root.querySelector('[data-mg-support-form]');
    const input = root.querySelector('[data-mg-support-input]');
    const count = root.querySelector('[data-mg-support-count]');
    const statusNode = root.querySelector('[data-mg-support-status]');
    const sendButton = form ? form.querySelector('[type="submit"]') : null;
    let lastMessageId = Number(config.lastMessageId || 0);
    let sending = false;
    let pendingClientId = null;

    const escapeHtml = (value) =>
        String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#39;');

    const appendMessage = (message) => {
        if (!log || !message || !message.id) {
            return;
        }

        if (log.querySelector(`[data-mg-message-id="${message.id}"]`)) {
            lastMessageId = Math.max(lastMessageId, Number(message.id));
            return;
        }

        const isPatient = message.sender_type === 'patient';
        const row = document.createElement('article');
        row.className = `mg-chat-row ${isPatient ? 'mg-chat-row-patient' : 'mg-chat-row-ai'}${
            message.sender_type === 'admin' ? ' mg-chat-row-admin' : ''
        }${message.sender_type === 'system' ? ' mg-chat-row-system' : ''}`;
        row.dataset.mgMessageId = String(message.id);

        const bubble = `
            <div>
                <div class="mg-support-meta">${escapeHtml(message.sender_label || message.sender_type)} · ${escapeHtml(message.created_at || '')}</div>
                <div class="mg-chat-bubble">${escapeHtml(message.body || '')}</div>
            </div>
        `;

        if (isPatient) {
            row.innerHTML = `${bubble}<span class="mg-chat-avatar mg-chat-avatar-patient">${escapeHtml(config.initials || 'P')}</span>`;
        } else {
            row.innerHTML = `<span class="mg-chat-avatar" aria-hidden="true"></span>${bubble}`;
        }

        log.appendChild(row);
        log.scrollTop = log.scrollHeight;
        lastMessageId = Math.max(lastMessageId, Number(message.id));
    };

    const refreshCount = () => {
        if (!input || !count) {
            return;
        }

        count.textContent = `${input.value.length} / ${config.maxLength || 2000}`;
    };

    const poll = async () => {
        if (!config.pollUrl) {
            return;
        }

        try {
            const response = await fetch(`${config.pollUrl}?after_id=${lastMessageId}`, {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) {
                return;
            }

            const payload = await response.json();

            if (statusNode && payload.conversation?.status_label) {
                statusNode.textContent = payload.conversation.status_label;
            }

            (payload.messages || []).forEach(appendMessage);

            if (payload.conversation && payload.conversation.is_open === false && form) {
                form.remove();
            }
        } catch (error) {
            // Ignore transient poll failures.
        }
    };

    if (input) {
        input.addEventListener('input', refreshCount);
        refreshCount();
    }

    if (form && input && config.isOpen) {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (sending) {
                return;
            }

            const body = input.value.trim();

            if (!body) {
                return;
            }

            sending = true;

            if (sendButton) {
                sendButton.disabled = true;
            }

            if (!pendingClientId) {
                pendingClientId = crypto.randomUUID ? crypto.randomUUID() : `local-${Date.now()}`;
            }

            try {
                const response = await fetch(config.sendUrl, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': config.csrf,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        message: body,
                        client_message_id: pendingClientId,
                    }),
                });

                const payload = await response.json().catch(() => ({}));

                if (!response.ok) {
                    window.alert(payload.message || Object.values(payload.errors || {})[0]?.[0] || 'Unable to send message.');
                    return;
                }

                input.value = '';
                pendingClientId = null;
                refreshCount();

                if (payload.message) {
                    appendMessage(payload.message);
                }

                if (payload.ai_message) {
                    appendMessage(payload.ai_message);
                }

                if (statusNode && payload.conversation?.status_label) {
                    statusNode.textContent = payload.conversation.status_label;
                }
            } catch (error) {
                window.alert('Unable to send message right now.');
            } finally {
                sending = false;

                if (sendButton) {
                    sendButton.disabled = false;
                }
            }
        });
    }

    if (config.pollIntervalMs > 0) {
        window.setInterval(poll, Number(config.pollIntervalMs) || 4000);
    }

    if (log) {
        log.scrollTop = log.scrollHeight;
    }
})();
