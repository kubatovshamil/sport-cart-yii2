const { createApp, computed, onMounted, ref, watch } = Vue;

createApp({
    setup() {
        const catalog = ref(null);
        const loading = ref(true);
        const loadError = ref(null);
        const cart = ref({});
        const registered = ref(true);
        const promoCode = ref('');
        const delivery = ref('standard');
        const demoNow = ref('');
        const result = ref(null);
        const error = ref(null);
        const calculating = ref(false);

        const products = computed(() => catalog.value?.products ?? []);
        const categories = computed(() => catalog.value?.categories ?? []);
        const promoCodes = computed(() => catalog.value?.promo_codes ?? []);
        const activePromoCodes = computed(() => promoCodes.value.filter((promo) => promo.active_now));

        const cartLines = computed(() => products.value
            .filter((product) => (cart.value[product.id] ?? 0) > 0)
            .map((product) => ({
                product,
                quantity: cart.value[product.id],
            })));

        const cartCount = computed(() => cartLines.value.reduce(
            (total, line) => total + line.quantity,
            0,
        ));

        const money = (value) => `${new Intl.NumberFormat('ru-RU').format(Number(value) || 0)} ₽`;

        const formatDate = (value) => {
            if (!value) {
                return '';
            }

            const date = new Date(value);

            if (Number.isNaN(date.getTime())) {
                return value;
            }

            return date.toLocaleString('ru-RU', {
                timeZone: 'Europe/Moscow',
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
            });
        };

        const serverTimeLabel = computed(() => formatDate(catalog.value?.server_time));

        const categoryLabel = (product) => {
            const names = product.category_ids
                .map((id) => categories.value.find((category) => category.id === id)?.title)
                .filter(Boolean);

            return names[0] ?? 'Без категории';
        };

        const activePromoFor = (product) => {
            const byId = new Map(categories.value.map((category) => [category.id, category]));
            let best = null;

            for (const categoryId of product.category_ids) {
                let current = byId.get(categoryId);
                const seen = new Set();

                while (current && !seen.has(current.id)) {
                    seen.add(current.id);

                    if (!current.hidden && current.promotion?.active_now) {
                        if (!best || current.promotion.percent > best.percent) {
                            best = {
                                ...current.promotion,
                                category: current.title,
                            };
                        }
                    }

                    current = current.parent_id ? byId.get(current.parent_id) : null;
                }
            }

            return best;
        };

        const deliveryReason = (reason) => ({
            free_threshold_reached: 'бесплатно: порог бесплатной доставки достигнут',
            below_free_threshold: 'ниже порога бесплатной доставки',
            express_always_paid: 'экспресс-доставка не бывает бесплатной',
        }[reason] ?? reason);

        const resetResult = () => {
            result.value = null;
            error.value = null;
        };

        const add = (product) => {
            cart.value = {
                ...cart.value,
                [product.id]: (cart.value[product.id] ?? 0) + 1,
            };
            resetResult();
        };

        const inc = (product) => add(product);

        const dec = (product) => {
            const next = { ...cart.value };
            const quantity = (next[product.id] ?? 0) - 1;

            if (quantity <= 0) {
                delete next[product.id];
            } else {
                next[product.id] = quantity;
            }

            cart.value = next;
            resetResult();
        };

        const clearCart = () => {
            cart.value = {};
            resetResult();
        };

        const nowParam = () => {
            if (!demoNow.value) {
                return null;
            }

            return demoNow.value.length === 16
                ? `${demoNow.value}:00+03:00`
                : `${demoNow.value}+03:00`;
        };

        const calculate = async () => {
            if (!cartCount.value || calculating.value) {
                return;
            }

            calculating.value = true;
            resetResult();

            try {
                const payload = {
                    customer: { registered: registered.value },
                    items: cartLines.value.map((line) => ({
                        product_id: line.product.id,
                        quantity: line.quantity,
                    })),
                    promo_code: promoCode.value.trim() ? promoCode.value.trim() : null,
                    delivery: delivery.value,
                };

                const now = nowParam();

                if (now) {
                    payload.now = now;
                }

                const response = await fetch('/api/cart/calculate', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                    },
                    body: JSON.stringify(payload),
                });

                const data = await response.json().catch(() => ({}));

                if (!response.ok) {
                    error.value = data.error ?? {
                        code: `HTTP_${response.status}`,
                        message: 'Не удалось рассчитать корзину.',
                    };
                    return;
                }

                result.value = data;
            } catch (exception) {
                error.value = {
                    code: 'NETWORK_ERROR',
                    message: exception.message || 'Не удалось выполнить запрос.',
                };
            } finally {
                calculating.value = false;
            }
        };

        const loadCatalog = async () => {
            loading.value = true;
            loadError.value = null;

            try {
                const response = await fetch('/api/catalog', {
                    headers: { Accept: 'application/json' },
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                catalog.value = await response.json();
            } catch (exception) {
                loadError.value = {
                    code: 'CATALOG_ERROR',
                    message: exception.message || 'Не удалось загрузить каталог.',
                };
            } finally {
                loading.value = false;
            }
        };

        watch([registered, promoCode, delivery, demoNow], resetResult);

        onMounted(loadCatalog);

        return {
            products,
            categories,
            activePromoCodes,
            cartLines,
            cartCount,
            serverTimeLabel,
            loading,
            loadError,
            registered,
            promoCode,
            delivery,
            demoNow,
            result,
            error,
            calculating,
            money,
            formatDate,
            categoryLabel,
            activePromoFor,
            deliveryReason,
            add,
            inc,
            dec,
            clearCart,
            calculate,
        };
    },
}).mount('#app');
