document.addEventListener('alpine:init', () => {
    window.Alpine.directive('checklist-sort', (list, { expression }, { evaluate, cleanup }) => {
        const rows = () => Array.from(list.querySelectorAll('.checklist-item'));
        const listeners = new AbortController();
        let drag = null;
        let frame;
        let landing;

        function move(from, to) {
            if (to < 0 || to >= rows().length || from === to) return;

            evaluate(expression, { scope: { from, to } });
            window.Alpine.nextTick(() => rows()[to]?.querySelector('[data-checklist-handle]')?.focus());
        }

        function start(event) {
            const handle = event.target.closest('[data-checklist-handle]');
            if (drag || !handle || handle.disabled || !event.isPrimary || event.button !== 0) return;

            const row = handle.closest('.checklist-item');
            const items = rows();
            const from = items.indexOf(row);
            if (items.length < 2 || from < 0) return;

            landing?.cancel();
            handle.setPointerCapture(event.pointerId);
            const boxes = items.map(item => item.getBoundingClientRect());
            const origin = boxes[from];
            drag = {
                pointerId: event.pointerId,
                items, boxes, origin, from, to: from,
                startY: event.clientY,
                x: event.clientX,
                y: event.clientY,
                offsetX: event.clientX - origin.left,
                offsetY: event.clientY - origin.top,
                step: origin.height + boxes[1].top - boxes[0].bottom,
            };
        }

        function lift() {
            const { items, from, origin } = drag;
            const card = items[from].cloneNode(true);
            card.inert = true;
            card.setAttribute('aria-hidden', 'true');
            card.setAttribute('x-ignore', '');
            card.classList.add('checklist-floating');
            card.style.width = `${origin.width}px`;
            drag.card = card;
            list.closest('dialog').append(card);
            list.dataset.sorting = '';
            list.style.setProperty('--slot-height', `${origin.height}px`);
            items[from].dataset.dragging = '';
        }

        function track(event) {
            if (!drag || drag.pointerId !== event.pointerId) return;

            drag.x = event.clientX;
            drag.y = event.clientY;
            if (!drag.card && Math.abs(drag.y - drag.startY) >= 5) {
                lift();
                frame = requestAnimationFrame(update);
            }
        }

        function updateTarget() {
            const { items, boxes, origin, from, x, y, offsetX, offsetY, card, step } = drag;
            card.style.transform = `translate3d(${x - offsetX}px, ${y - offsetY}px, 0)`;

            // Use the original positions so the animated rows never change their own hit areas.
            const source = items[from].getBoundingClientRect();
            const pointer = y + origin.top - source.top;
            const target = boxes.findIndex(box => pointer < box.bottom);
            const to = target < 0 ? boxes.length - 1 : target;
            if (to !== drag.to) {
                items.forEach((item, index) => {
                    const shift = index >= to && index < from ? step : index > from && index <= to ? -step : 0;
                    item.style.translate = shift ? `0 ${shift}px` : '';
                });
                drag.to = to;
            }

            const edge = to > from ? boxes[to].bottom - origin.height : boxes[to].top;
            const slot = source.top - list.getBoundingClientRect().top + list.scrollTop + edge - origin.top;
            list.style.setProperty('--slot-top', `${slot}px`);
        }

        function update() {
            const bounds = list.getBoundingClientRect();
            const container = list.closest('form').getBoundingClientRect();
            const top = Math.max(bounds.top, container.top);
            const bottom = Math.min(bounds.bottom, container.bottom);
            const scroll = drag.y < top + 32 ? -10 : drag.y > bottom - 32 ? 10 : 0;
            if (scroll) {
                const previous = list.scrollTop;
                list.scrollTop += scroll;
                if (list.scrollTop === previous) list.parentElement.closest('.overflow-y-auto')?.scrollBy(0, scroll);
            }

            updateTarget();
            frame = requestAnimationFrame(update);
        }

        function finish(event) {
            if (!drag || (event && event.pointerId !== drag.pointerId)) return;

            const dropped = event?.type === 'pointerup';
            if (dropped && drag.card) {
                drag.x = event.clientX;
                drag.y = event.clientY;
                updateTarget();
            }

            const { items, from, to, card } = drag;
            cancelAnimationFrame(frame);
            frame = null;
            drag = null;
            if (!card) return;

            delete list.dataset.sorting;
            list.style.removeProperty('--slot-top');
            list.style.removeProperty('--slot-height');
            delete items[from].dataset.dragging;
            items.forEach(item => { item.style.translate = ''; });
            card.remove();
            if (dropped) move(from, to);

            const destination = items[dropped ? to : from];
            if (!destination.isConnected || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

            window.Alpine.nextTick(() => {
                const rect = destination.getBoundingClientRect();
                const start = new DOMMatrix(card.style.transform);
                landing = destination.animate([
                    { translate: `${start.m41 - rect.left}px ${start.m42 - rect.top}px` },
                    { translate: '0 0' },
                ], { duration: 150, easing: 'ease-out' });
            });
        }

        function keydown(event) {
            if (event.key === 'Escape' && drag) {
                event.preventDefault();
                event.stopPropagation();
                finish();
                return;
            }
            if (!event.target.matches('[data-checklist-handle]') || !list.contains(event.target)) return;
            if (event.key !== 'ArrowUp' && event.key !== 'ArrowDown') return;

            event.preventDefault();
            const from = rows().indexOf(event.target.closest('.checklist-item'));
            move(from, from + (event.key === 'ArrowUp' ? -1 : 1));
        }

        const options = { signal: listeners.signal };
        list.addEventListener('pointerdown', start, options);
        list.addEventListener('pointermove', track, options);
        list.addEventListener('pointerup', finish, options);
        list.addEventListener('pointercancel', finish, options);
        list.addEventListener('lostpointercapture', finish, options);
        document.addEventListener('keydown', keydown, { ...options, capture: true });
        cleanup(() => {
            finish();
            landing?.cancel();
            listeners.abort();
        });
    });
});
