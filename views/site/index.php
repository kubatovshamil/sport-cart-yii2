<?php

/** @var yii\web\View $this */
?>
<div id="app" v-cloak>
    <header class="topbar">
        <div class="brand">
            <div class="brand-mark">SC</div>
            <div>
                <div class="brand-name">SPORTCART</div>
                <div class="brand-sub">спортпит и мерч · расчёт корзины</div>
            </div>
        </div>
        <div class="topbar-meta">
            <span class="live-dot"></span>
            Москва · <span v-text="serverTimeLabel"></span>
        </div>
    </header>

    <main class="layout">
        <section class="catalog">
            <div class="section-head">
                <div>
                    <h1>Витрина</h1>
                    <p class="muted">Цены в рублях. Скидки, подарок и доставку считает API.</p>
                </div>
                <div class="pill">{{ products.length }} товаров</div>
            </div>

            <div v-if="loadError" class="alert alert-error">
                <strong>{{ loadError.code }}</strong>
                <span>{{ loadError.message }}</span>
            </div>

            <div v-if="loading" class="loading">Загружаем каталог…</div>

            <div v-else class="product-grid">
                <article class="product-card" v-for="product in products" :key="product.id">
                    <div class="product-top">
                        <span class="product-category">{{ categoryLabel(product) }}</span>
                        <span class="product-seller">{{ product.seller.name }}</span>
                    </div>
                    <h2>{{ product.name }}</h2>
                    <div class="product-price-row">
                        <div class="price">{{ money(product.price) }}</div>
                        <button class="btn btn-add" @click="add(product)">В корзину</button>
                    </div>
                    <div v-if="activePromoFor(product)" class="promo-badge">
                        {{ activePromoFor(product).title }} · −{{ activePromoFor(product).percent }}%
                    </div>
                </article>
            </div>
        </section>

        <aside class="cart-panel">
            <div class="panel-head">
                <div>
                    <h2>Корзина</h2>
                    <p class="muted">{{ cartCount }} шт.</p>
                </div>
                <button v-if="cartCount" class="link" @click="clearCart">Очистить</button>
            </div>

            <div v-if="!cartLines.length" class="empty-cart">
                <div class="empty-icon">+</div>
                <p>Добавьте товары из витрины</p>
            </div>

            <div v-else class="cart-lines">
                <div class="cart-line" v-for="line in cartLines" :key="line.product.id">
                    <div class="cart-line-info">
                        <div class="cart-line-name">{{ line.product.name }}</div>
                        <div class="cart-line-price">{{ money(line.product.price) }} × {{ line.quantity }}</div>
                    </div>
                    <div class="qty">
                        <button type="button" @click="dec(line.product)" aria-label="Уменьшить количество">−</button>
                        <span>{{ line.quantity }}</span>
                        <button type="button" @click="inc(line.product)" aria-label="Увеличить количество">+</button>
                    </div>
                    <div class="cart-line-sum">{{ money(line.product.price * line.quantity) }}</div>
                </div>
            </div>

            <div class="checkout-settings">
                <label class="switch-row">
                    <span>
                        <strong>Зарегистрированный покупатель</strong>
                        <small>скидка 5% на товары</small>
                    </span>
                    <input type="checkbox" v-model="registered">
                </label>

                <label class="field">
                    <span>Промокод</span>
                    <input
                        v-model.trim="promoCode"
                        type="text"
                        placeholder="SPORT10"
                        autocomplete="off"
                        @keyup.enter="calculate"
                    >
                </label>
                <div class="chips" v-if="activePromoCodes.length">
                    <button
                        type="button"
                        class="chip"
                        v-for="promo in activePromoCodes"
                        :key="promo.code"
                        :title="promo.title"
                        @click="promoCode = promo.code"
                    >
                        {{ promo.code }} · −{{ promo.percent }}%
                    </button>
                </div>

                <div class="field">
                    <span>Доставка</span>
                    <div class="segmented">
                        <button type="button" :class="{ active: delivery === 'standard' }" @click="delivery = 'standard'">
                            Стандарт
                        </button>
                        <button type="button" :class="{ active: delivery === 'express' }" @click="delivery = 'express'">
                            Экспресс
                        </button>
                    </div>
                </div>

                <details class="advanced">
                    <summary>Демо-дата расчёта</summary>
                    <label class="field">
                        <span>Проверить акции на дату (Москва)</span>
                        <input v-model="demoNow" type="datetime-local" step="60">
                    </label>
                    <p class="hint">Пусто — текущее время сервера.</p>
                </details>
            </div>

            <button class="btn btn-calculate" type="button" @click="calculate" :disabled="!cartCount || calculating">
                {{ calculating ? 'Считаем…' : 'Рассчитать корзину' }}
            </button>

            <div v-if="error" class="alert alert-error">
                <strong>{{ error.code }}</strong>
                <span>{{ error.message }}</span>
            </div>

            <div v-if="result" class="result">
                <div class="result-total">
                    <span>Итого</span>
                    <strong>{{ money(result.summary.total) }}</strong>
                </div>

                <div class="summary">
                    <div class="summary-row">
                        <span>Товары без скидок</span>
                        <span>{{ money(result.summary.base_subtotal) }}</span>
                    </div>
                    <div class="summary-row discount">
                        <span>Скидки</span>
                        <span>−{{ money(result.summary.discount_total) }}</span>
                    </div>
                    <div class="summary-row">
                        <span>Доставка · {{ result.summary.delivery.title }}</span>
                        <span>{{ result.summary.delivery.free ? 'бесплатно' : money(result.summary.delivery.cost) }}</span>
                    </div>
                    <div class="summary-note">{{ deliveryReason(result.summary.delivery.reason) }}</div>
                </div>

                <div v-if="result.summary.gift" class="result-note gift">
                    <span class="note-icon">★</span>
                    <span>Подарок: <strong>{{ result.summary.gift.name }}</strong></span>
                </div>

                <div v-if="result.promo_code" class="result-note success">
                    <span class="note-icon">%</span>
                    <span>
                        Промокод <strong>{{ result.promo_code.code }}</strong> применён:
                        −{{ money(result.promo_code.discount_amount) }}
                    </span>
                </div>

                <div class="result-block">
                    <h3>Строки заказа</h3>
                    <div class="result-line" v-for="line in result.lines" :key="line.product_id">
                        <div class="result-line-main">
                            <div class="result-line-name">{{ line.name }} × {{ line.quantity }}</div>
                            <div class="discounts" v-if="line.discounts.length">
                                <span class="discount-tag" v-for="discount in line.discounts" :key="discount.source + discount.id">
                                    {{ discount.title }} · −{{ discount.percent }}%
                                </span>
                            </div>
                        </div>
                        <div class="result-line-total">{{ money(line.total) }}</div>
                    </div>
                </div>

                <div class="result-block">
                    <h3>Платежи</h3>
                    <div class="payments">
                        <div class="payment" v-for="payment in result.payments" :key="payment.legal_entity.id">
                            <div class="payment-head">
                                <span>{{ payment.legal_entity.name }}</span>
                                <strong>{{ money(payment.amount) }}</strong>
                            </div>
                            <div class="payment-detail">
                                товары {{ money(payment.goods_total) }} · доставка {{ money(payment.delivery) }}
                            </div>
                        </div>
                    </div>
                </div>

                <p class="result-time">Расчёт на {{ formatDate(result.calculated_at) }} (Москва)</p>
            </div>
        </aside>
    </main>

    <footer>
        <span>Тестовое задание · PHP 8.5 · Yii2 2.0.55 · Vue 3</span>
        <span>Данные каталога и правила лежат в <code>config/</code></span>
    </footer>
</div>
