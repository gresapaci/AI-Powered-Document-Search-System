import api from './api';

export const searchService = {

    search(
        organizationId,
        query,
        topK = 5,
        filters = {}
    ) {

        return api.post(
            `/organizations/${organizationId}/search`,
            {
                query,
                top_k: topK,
                filters,
            },
            {
                timeout: 150000,
            }
        );
    },

    ask(
        organizationId,
        query,
        topK = 3,
        filters = {}
    ) {

        return api.post(
            `/organizations/${organizationId}/ask`,
            {
                query,
                top_k: topK,
                filters,
            },
            {
                timeout: 320000,
            }
        );
    },

    async askStream(
        organizationId,
        query,
        topK = 3,
        filters = {},
        onEvent,
        signal
    ) {

        const csrfToken = document
            .querySelector('meta[name="csrf-token"]')
            ?.getAttribute('content');

        const response = await fetch(
            `/organizations/${organizationId}/ask-stream`,
            {
                method: 'POST',

                credentials: 'same-origin',

                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/x-ndjson, application/json',
                    'X-CSRF-TOKEN': csrfToken || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },

                body: JSON.stringify({
                    query,
                    top_k: topK,
                    filters,
                }),

                signal,
            }
        );

        if (!response.ok) {

            const error = await response.json()
                .catch(() => ({}));

            throw new Error(
                error.message
                || `Request failed (${response.status}).`
            );
        }

        const contentType = response.headers
            .get('content-type') || '';

        if (!contentType.includes('application/x-ndjson')) {

            throw new Error(
                'Unexpected response format.'
            );
        }

        if (!response.body) {

            throw new Error(
                'Streaming is not supported.'
            );
        }

        const reader = response.body.getReader();

        const decoder = new TextDecoder();

        let buffer = '';

        let completed = false;

        const processLine = (line) => {

            if (!line.trim()) {
                return;
            }

            const event = JSON.parse(line);

            if (event.type === 'error') {

                throw new Error(
                    event.message
                    || 'AI generation failed.'
                );
            }

            onEvent(event);

            if (event.type === 'done') {

                completed = true;
            }
        };

        try {

            while (!completed) {

                const { done, value } =
                    await reader.read();

                if (done) {

                    buffer += decoder.decode();

                    break;
                }

                buffer += decoder.decode(
                    value,
                    {
                        stream: true,
                    }
                );

                let newlineIndex;

                while (
                    (newlineIndex = buffer.indexOf('\n'))
                    !== -1
                ) {

                    const line = buffer.slice(
                        0,
                        newlineIndex
                    );

                    buffer = buffer.slice(
                        newlineIndex + 1
                    );

                    processLine(line);

                    if (completed) {
                        break;
                    }
                }
            }

            if (!completed && buffer.trim()) {

                processLine(buffer);
            }

            if (!completed) {

                throw new Error(
                    'The response ended unexpectedly.'
                );
            }

        } finally {

            await reader.cancel().catch(() => {});

            reader.releaseLock();
        }
    },

    getHistory(organizationId) {

        return api.get(
            `/organizations/${organizationId}/search-history`
        );
    },
};
