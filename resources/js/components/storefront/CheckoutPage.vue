<template>
  <div class="checkout-page" dir="rtl">
    <StorefrontNav />

    <div class="checkout-shell">
      <h1>إتمام الطلب</h1>

      <div v-if="!store.authToken" class="empty-state">
        <p>لتأكيد الطلب لازم تكوني مسجّلة دخول.</p>
        <a :href="loginHref" class="btn btn-primary">دخول / تسجيل</a>
      </div>
      <div v-else-if="loading" class="loading-row">جاري تحميل الدفع…</div>
      <div v-else-if="!cartItems.length && !guestExternalItems.length" class="empty-state">
        <p>سلتك فارغة.</p>
        <a href="/" class="btn btn-primary">تصفّح المنتجات</a>
      </div>
      <div v-else class="checkout-grid">
        <div class="checkout-main">
          <!-- Address: the default one is already chosen; «تغيير» opens a picker -->
          <section class="checkout-section address-section">
            <div class="section-head">
              <h2>عنوان التوصيل</h2>
              <button v-if="addresses.length" type="button" class="linkish" @click="openSheet('list')">
                تغيير
              </button>
            </div>

            <button
              v-if="selectedAddress"
              type="button"
              class="addr-card"
              @click="openSheet('list')"
            >
              <span class="addr-pin" aria-hidden="true">
                <svg viewBox="0 0 24 24" width="22" height="22"><path fill="currentColor" d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
              </span>
              <span class="addr-body">
                <span class="addr-top">
                  <strong>{{ selectedAddress.recipient_name }}</strong>
                  <span class="addr-phone" dir="ltr">{{ selectedAddress.phone }}</span>
                  <span class="badge">{{ selectedAddress.label || selectedAddress.label_type_ar }}</span>
                </span>
                <span class="addr-line">
                  {{ [selectedAddress.city, selectedAddress.state].filter(Boolean).join(' · ') }} — {{ selectedAddress.street_address }}
                </span>
              </span>
              <span class="chev" aria-hidden="true">‹</span>
            </button>

            <div v-if="selectedAddress && !selectedAddress.has_coordinates" class="pin-warning">
              <span>الموقع مش محدد على الخريطة، والمندوب بحاجته.</span>
              <button type="button" class="btn btn-ghost sm" @click="editAddress(selectedAddress)">حدّدي الموقع</button>
            </div>

            <div v-if="!addresses.length" class="inline-form">
              <p class="muted">أضيفي عنوان التوصيل مرة وحدة، وبيتحفظ للطلبات الجاية.</p>
              <AddressForm
                :key="formKey"
                :initial="formInitial"
                :saving="savingAddress"
                :error="addressError"
                :show-cancel="false"
                submit-label="حفظ العنوان"
                title=""
                @submit="saveAddress"
              />
            </div>
          </section>

          <!-- Items preview -->
          <section class="checkout-section">
            <div class="section-head">
              <h2>القطع ({{ itemsCount }})</h2>
              <a href="/cart" class="linkish">تعديل السلة</a>
            </div>
            <div class="items-strip">
              <div v-for="item in cartItems" :key="'l' + item.id" class="strip-item">
                <img v-if="itemImage(item)" :src="itemImage(item)" :alt="item.product?.name" loading="lazy" />
                <span v-if="item.quantity > 1" class="qty-chip">×{{ item.quantity }}</span>
                <span v-if="variantLabel(item)" class="var-chip">{{ variantLabel(item) }}</span>
              </div>
              <div v-for="item in guestExternalItems" :key="'e' + item.id" class="strip-item">
                <img v-if="item.image" :src="item.image" :alt="item.product_name" loading="lazy" />
                <span v-if="item.quantity > 1" class="qty-chip">×{{ item.quantity }}</span>
              </div>
            </div>
          </section>

          <!-- Shipping -->
          <section class="checkout-section">
            <h2>طريقة الشحن</h2>
            <div class="choice-list">
              <label
                v-for="(m, key) in shippingMethods"
                :key="key"
                class="choice"
                :class="{ selected: shippingMethod === key }"
              >
                <input type="radio" :value="key" v-model="shippingMethod" />
                <span class="choice-body">
                  <strong>{{ m.label }}</strong>
                  <span>{{ m.eta }}</span>
                </span>
                <span class="choice-price">{{ m.fee > 0 ? formatSyp(aedToSypAmount(m.fee, 'product')) : 'مجاني' }}</span>
              </label>
            </div>
          </section>

          <!-- Payment -->
          <section class="checkout-section">
            <h2>طريقة الدفع</h2>
            <div class="choice-list">
              <label
                v-for="(label, key) in filteredPaymentMethods"
                :key="key"
                class="choice"
                :class="{ selected: paymentMethod === key }"
              >
                <input type="radio" :value="key" v-model="paymentMethod" />
                <img v-if="paymentIcons[key]" :src="paymentIcons[key]" :alt="label" class="pay-icon" />
                <span class="choice-body">
                  <strong>{{ label }}</strong>
                  <span v-if="paymentAccounts[key]" class="account-hint">{{ paymentAccounts[key] }}</span>
                  <span v-if="paymentMethod === key && paymentInstructions[key]">{{ fillAmount(paymentInstructions[key]) }}</span>
                </span>
              </label>
            </div>

            <div class="proof-box" :class="{ 'has-error': !!proofError }" v-if="needsProofBox">
              <p class="proof-rule">{{ proofHint }}</p>

              <label v-if="allowsCode" :class="{ 'label-error': !!proofError && proofErrorField === 'code' }">
                {{ paymentMethod === 'sham_cash' ? 'كود شام كاش (إلزامي)' : 'كود التحويل / كود العملية' }}
              </label>
              <input
                v-if="allowsCode"
                ref="transferCodeInput"
                v-model="transferCode"
                class="proof-input"
                :class="{ 'is-invalid': !!proofError && proofErrorField === 'code' }"
                :placeholder="paymentMethod === 'sham_cash' ? 'أدخلي كود شام كاش' : 'كود التحويل (اختياري إذا رفعِت الوصل)'"
                dir="ltr"
                autocomplete="off"
                @input="clearProofError"
              />

              <label v-if="allowsReceipt" :class="{ 'label-error': !!proofError && proofErrorField === 'receipt' }">صورة الوصل</label>
              <input
                v-if="allowsReceipt"
                ref="receiptInput"
                type="file"
                accept="image/*"
                class="proof-input"
                :class="{ 'is-invalid': !!proofError && proofErrorField === 'receipt' }"
                @change="onReceiptPicked"
              />
              <p v-if="receiptFile" class="file-name">تم اختيار: {{ receiptFile.name }}</p>
              <p v-if="proofError" class="field-error" role="alert">{{ proofError }}</p>
            </div>
            <p class="proof-rule soft" v-else-if="paymentMethod">{{ proofHint }}</p>
          </section>

          <!-- Optional extras, folded away like Shein -->
          <section class="checkout-section extras">
            <details :open="!!appliedCoupon">
              <summary>
                <span>كوبون الخصم</span>
                <em v-if="appliedCoupon" class="ok">{{ appliedCoupon.code }} −{{ formatSyp(appliedCoupon.discount_syp) }}</em>
              </summary>
              <div class="coupon-row">
                <input v-model="couponCode" type="text" placeholder="كود الخصم" dir="ltr" :disabled="!!appliedCoupon" />
                <button v-if="!appliedCoupon" type="button" class="btn btn-secondary sm" @click="applyCoupon">تطبيق</button>
                <button v-else type="button" class="btn btn-ghost sm" @click="clearCoupon">إزالة</button>
              </div>
              <p v-if="couponMsg" class="hint" :class="{ err: couponError, okmsg: !couponError }">{{ couponMsg }}</p>
            </details>
            <details v-if="walletAvailable > 0 || pointsUsed > 0">
              <summary><span>المحفظة والنقاط</span><em>متاح {{ formatSyp(walletAvailable) }}</em></summary>
              <label class="wallet-row">
                <span>استخدام رصيد المحفظة</span>
                <input v-model.number="walletAmountSyp" type="number" min="0" :max="walletAvailable" step="1" />
              </label>
              <label class="wallet-row">
                <span>استخدام نقاط (1 نقطة = 1 ل.س)</span>
                <input v-model.number="pointsUsed" type="number" min="0" step="1" />
              </label>
            </details>
            <details>
              <summary><span>ملاحظات الطلب</span><em v-if="customerNotes.trim()">✓</em></summary>
              <textarea v-model="customerNotes" class="notes-area" rows="2" placeholder="ملاحظات للتوصيل أو الطلب…"></textarea>
            </details>
            <details :open="isGift">
              <summary><span>إرسال كهدية</span><em v-if="isGift">✓</em></summary>
              <label class="gift-toggle">
                <input type="checkbox" v-model="isGift" />
                <span>هذا الطلب هدية</span>
              </label>
              <div v-if="isGift" class="gift-box">
                <label class="gift-toggle">
                  <input type="checkbox" v-model="giftWrapping" />
                  <span>تغليف هدية (+{{ formatSyp(aedToSypAmount(giftWrapFee, 'product')) }})</span>
                </label>
                <label>اسم المستلم<input v-model="giftRecipientName" type="text" /></label>
                <label>هاتف المستلم<input v-model="giftRecipientPhone" type="text" dir="ltr" /></label>
                <label>عنوان المستلم<textarea v-model="giftRecipientAddress" rows="2"></textarea></label>
                <label>رسالة الهدية<textarea v-model="giftMessage" rows="2" placeholder="كل عام وأنتِ بخير…"></textarea></label>
              </div>
            </details>
          </section>
        </div>

        <aside class="order-summary">
          <h2>ملخص الطلب</h2>
          <div v-for="(group, vendorName) in groupedItems" :key="vendorName" class="summary-vendor">
            <strong>وصلة — {{ vendorName }}</strong>
            <div v-for="item in group" :key="item.id" class="summary-item">
              <span>{{ item.product?.name }} &times; {{ item.quantity }}</span>
              <span>{{ moneyLine(unitPrice(item), item.quantity, item.product?.pricing_kind || 'product') }}</span>
            </div>
          </div>
          <div v-if="guestExternalItems.length" class="summary-vendor">
            <strong>مواقع خارجية (بنفس الطلبية)</strong>
            <div v-for="item in guestExternalItems" :key="item.id" class="summary-item">
              <span>
                <em class="src-tag">{{ item.platform?.name || 'خارجي' }}</em>
                {{ item.product_name }} &times; {{ item.quantity }}
              </span>
              <span>{{ money(item.unit_price * item.quantity) }}</span>
            </div>
          </div>
          <div class="summary-row">
            <span>المجموع الفرعي</span>
            <span>{{ formatSyp(subtotalSyp) }}</span>
          </div>
          <div class="summary-row">
            <span>الشحن</span>
            <span>{{ shippingFeeSyp > 0 ? formatSyp(shippingFeeSyp) : 'مجاني' }}</span>
          </div>
          <div v-if="isGift && giftWrapping" class="summary-row">
            <span>تغليف هدية</span>
            <span>{{ formatSyp(giftWrapFeeSyp) }}</span>
          </div>
          <div v-if="appliedCoupon" class="summary-row discount">
            <span>خصم ({{ appliedCoupon.code }})</span>
            <span>−{{ formatSyp(appliedCoupon.discount_syp) }}</span>
          </div>
          <div v-if="walletAmountSyp > 0 || pointsUsed > 0" class="summary-row discount">
            <span>محفظة / نقاط</span>
            <span>−{{ formatSyp(Number(walletAmountSyp || 0) + Number(pointsUsed || 0)) }}</span>
          </div>
          <div class="summary-row total-row">
            <span>الإجمالي</span>
            <span>{{ checkoutTotalSyp }}</span>
          </div>
          <button
            type="button"
            class="btn btn-primary place-order-btn desktop-only"
            :disabled="!canPlace"
            @click="placeOrder"
          >
            {{ placingOrder ? 'جاري تأكيد الطلب…' : 'تأكيد الطلب' }}
          </button>
          <p v-if="orderError" class="feedback error desktop-only">{{ orderError }}</p>
        </aside>
      </div>
    </div>

    <!-- Sticky bottom bar (mobile), like Shein / Temu -->
    <div v-if="store.authToken && !loading && (cartItems.length || guestExternalItems.length)" class="sticky-bar">
      <p v-if="orderError" class="feedback error">{{ orderError }}</p>
      <div class="sticky-row">
        <div class="sticky-total">
          <span>الإجمالي</span>
          <strong>{{ checkoutTotalSyp }}</strong>
        </div>
        <button type="button" class="btn btn-primary" :disabled="!canPlace" @click="placeOrder">
          {{ placingOrder ? 'جاري التأكيد…' : `تأكيد الطلب (${itemsCount})` }}
        </button>
      </div>
    </div>

    <!-- Address picker / form sheet -->
    <div v-if="sheet" class="sheet-backdrop" @click.self="closeSheet">
      <div class="sheet" role="dialog" aria-modal="true">
        <div class="sheet-head">
          <button v-if="sheet === 'form' && addresses.length" type="button" class="linkish" @click="sheet = 'list'">رجوع</button>
          <h3>{{ sheet === 'list' ? 'اختاري عنوان التوصيل' : (formInitial?.id ? 'تعديل العنوان' : 'عنوان جديد') }}</h3>
          <button type="button" class="sheet-close" aria-label="إغلاق" @click="closeSheet">×</button>
        </div>

        <div v-if="sheet === 'list'" class="sheet-body">
          <div
            v-for="addr in addresses"
            :key="addr.id"
            class="sheet-addr"
            :class="{ selected: selectedAddressId === addr.id }"
            role="button"
            tabindex="0"
            @click="pickAddress(addr)"
            @keydown.enter="pickAddress(addr)"
          >
            <span class="radio-dot" aria-hidden="true" />
            <span class="addr-body">
              <span class="addr-top">
                <strong>{{ addr.recipient_name }}</strong>
                <span class="addr-phone" dir="ltr">{{ addr.phone }}</span>
                <span class="badge">{{ addr.label || addr.label_type_ar }}</span>
                <span v-if="addr.is_default" class="badge soft">افتراضي</span>
              </span>
              <span class="addr-line">{{ [addr.city, addr.state].filter(Boolean).join(' · ') }} — {{ addr.street_address }}</span>
              <span v-if="!addr.has_coordinates" class="pin-line">يحتاج تحديد موقع</span>
            </span>
            <button type="button" class="linkish" @click.stop="editAddress(addr)">تعديل</button>
          </div>
          <button type="button" class="btn btn-ghost add-addr" @click="newAddress">+ إضافة عنوان جديد</button>
        </div>

        <div v-else class="sheet-body">
          <AddressForm
            :key="formKey"
            :initial="formInitial"
            :saving="savingAddress"
            :error="addressError"
            :show-cancel="false"
            submit-label="حفظ واستخدام هذا العنوان"
            title=""
            @submit="saveAddress"
          />
        </div>
      </div>
    </div>

    <StorefrontFooter />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, nextTick, watch } from 'vue';
import api from '../../storefront/api';
import { store, refreshCartCount, getGuestCart, hydrateUser } from '../../storefront/store';
import { clearGuestExternalItems, clearGuestLocalItems } from '../../storefront/guestCart';
import { money, moneyLine, formatSyp, aedToSypAmount, loginUrl } from '../../storefront/format';
import StorefrontNav from './StorefrontNav.vue';
import StorefrontFooter from './StorefrontFooter.vue';
import AddressForm from './AddressForm.vue';

const cartItems = ref([]);
const guestExternalItems = ref([]);
const addresses = ref([]);
const loading = ref(true);
const loginHref = loginUrl('/checkout');

const sheet = ref(null); // null | list | form
const formInitial = ref(null);
const formKey = ref(0);

const shippingMethods = ref({});
const shippingMethod = ref('standard');
const giftWrapFee = ref(15);
const couponCode = ref(sessionStorage.getItem('wasla_coupon') || '');
const appliedCoupon = ref(null);
const couponMsg = ref('');
const couponError = ref(false);
const walletAmountSyp = ref(0);
const pointsUsed = ref(0);
const customerNotes = ref('');
const isGift = ref(false);
const giftWrapping = ref(false);
const giftMessage = ref('');
const giftRecipientName = ref('');
const giftRecipientPhone = ref('');
const giftRecipientAddress = ref('');

const paymentMethods = window.WASLA_PAYMENT_METHODS || {};
const paymentInstructions = window.WASLA_PAYMENT_INSTRUCTIONS || {};
const paymentIcons = window.WASLA_PAYMENT_ICONS || {};
const paymentAccounts = window.WASLA_PAYMENT_ACCOUNTS || {};
const paymentRules = window.WASLA_PAYMENT_RULES || {};

const filteredPaymentMethods = { ...paymentMethods };
const paymentMethod = ref(Object.keys(filteredPaymentMethods)[0] || 'sham_cash');
const transferCode = ref('');
const receiptFile = ref(null);
const transferCodeInput = ref(null);
const receiptInput = ref(null);
const proofError = ref('');
const proofErrorField = ref('');

const selectedAddressId = ref(null);
const savingAddress = ref(false);
const addressError = ref('');
const placingOrder = ref(false);
const orderError = ref('');

const walletAvailable = computed(() => Number(store.currentUser?.store_credit_syp || 0));

const selectedAddress = computed(() =>
  addresses.value.find((a) => a.id === selectedAddressId.value) || null
);

const allowsReceipt = computed(() => {
  const rules = paymentRules[paymentMethod.value] || {};
  const req = rules.require || [];
  const one = rules.require_one_of || [];
  return req.includes('receipt') || one.includes('receipt');
});
const allowsCode = computed(() => {
  const rules = paymentRules[paymentMethod.value] || {};
  const req = rules.require || [];
  const one = rules.require_one_of || [];
  return req.includes('transfer_code') || one.includes('transfer_code');
});
const proofHint = computed(() => {
  if (paymentMethod.value === 'cash_on_delivery') {
    return 'الدفع كامل عند التسليم — ما في تحويل مسبق.';
  }
  if (paymentMethod.value === 'store_credit') {
    return 'يُخصم من رصيد حسابك فوراً ويبدأ التجهيز.';
  }
  if (paymentMethod.value === 'sham_cash') {
    return 'شام كاش: كود العملية إلزامي. التأكيد النهائي من داشبورد وصلة.';
  }
  return 'الهرم / الفؤاد: ارفعي صورة الوصل أو أدخلي كود التحويل (واحد إلزامي). التأكيد من داشبورد وصلة.';
});

const needsProofBox = computed(() => {
  return ['al_haram', 'fouad', 'sham_cash'].includes(paymentMethod.value);
});

function fillAmount(text) {
  if (!text) return '';
  return String(text).replace('{amount}', checkoutTotalSyp.value);
}

function onReceiptPicked(e) {
  receiptFile.value = e.target.files?.[0] || null;
  clearProofError();
}

function clearProofError() {
  proofError.value = '';
  proofErrorField.value = '';
}

async function showProofError(message, field = 'code') {
  proofError.value = message;
  proofErrorField.value = field;
  orderError.value = message;
  await nextTick();
  const el = field === 'receipt' ? receiptInput.value : transferCodeInput.value;
  if (el) {
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.focus({ preventScroll: true });
  }
}

watch(paymentMethod, () => {
  clearProofError();
  transferCode.value = '';
  receiptFile.value = null;
});

function openSheet(kind) {
  addressError.value = '';
  sheet.value = kind;
}

function closeSheet() {
  sheet.value = null;
}

// Tapping an address in the picker selects it right away — no confirm step.
function pickAddress(addr) {
  selectedAddressId.value = addr.id;
  orderError.value = '';
  if (!addr.has_coordinates) {
    editAddress(addr);
    return;
  }
  closeSheet();
}

function newAddress() {
  formInitial.value = {
    is_default: addresses.value.length === 0,
    country: 'سوريا',
    label_type: 'home',
    label: 'البيت',
  };
  formKey.value += 1;
  openSheet('form');
}

function editAddress(addr) {
  formInitial.value = { ...addr };
  formKey.value += 1;
  openSheet('form');
}

async function saveAddress(payload) {
  savingAddress.value = true;
  addressError.value = '';
  try {
    const body = { ...payload };
    const id = body.id;
    delete body.id;
    delete body.label_type_ar;
    delete body.has_coordinates;
    delete body.created_at;
    delete body.updated_at;
    delete body.user_id;

    let saved;
    if (id) {
      const { data } = await api.put(`/addresses/${id}`, body);
      saved = data;
      addresses.value = addresses.value.map((a) => (a.id === saved.id ? saved : a));
    } else {
      const { data } = await api.post('/addresses', body);
      saved = data;
      addresses.value = [saved, ...addresses.value.filter((a) => a.id !== saved.id)];
    }

    if (saved.is_default) {
      addresses.value = addresses.value.map((a) => ({
        ...a,
        is_default: a.id === saved.id,
      }));
    }

    selectedAddressId.value = saved.id;
    orderError.value = '';
    closeSheet();
  } catch (e) {
    addressError.value = e?.response?.data?.errors
      ? Object.values(e.response.data.errors).flat().join(' ')
      : 'تعذّر حفظ العنوان.';
  } finally {
    savingAddress.value = false;
  }
}

const itemsCount = computed(() =>
  cartItems.value.reduce((n, i) => n + Number(i.quantity || 0), 0)
  + guestExternalItems.value.reduce((n, i) => n + Number(i.quantity || 0), 0)
);

// The button stays tappable; placeOrder explains what is missing.
const canPlace = computed(() => !placingOrder.value);

function itemImage(item) {
  return item.variant?.metadata?.images?.[0] || item.product?.image || null;
}

function variantLabel(item) {
  const m = item.variant?.metadata || {};
  return m.size || '';
}

function unitPrice(item) {
  const variant = item.variant;
  const product = item.product;
  if (variant) {
    return variant.sale_price ? Number(variant.sale_price) : Number(variant.price);
  }
  if (product) {
    return product.sale_price ? Number(product.sale_price) : Number(product.price);
  }
  return 0;
}

const groupedItems = computed(() => {
  const groups = {};
  for (const item of cartItems.value) {
    const vendorName = item.product?.vendor?.store_name || 'Wasla Store';
    if (!groups[vendorName]) groups[vendorName] = [];
    groups[vendorName].push(item);
  }
  return groups;
});

const subtotalAed = computed(() => {
  const local = cartItems.value.reduce((sum, item) => sum + unitPrice(item) * item.quantity, 0);
  const external = guestExternalItems.value.reduce(
    (sum, item) => sum + Number(item.unit_price || 0) * item.quantity,
    0
  );
  return local + external;
});

const subtotalSyp = computed(() => {
  const local = cartItems.value.reduce(
    (sum, item) => sum + aedToSypAmount(unitPrice(item), item.product?.pricing_kind || 'product') * item.quantity,
    0
  );
  const external = guestExternalItems.value.reduce(
    (sum, item) => sum + aedToSypAmount(item.unit_price, 'raw') * item.quantity,
    0
  );
  return local + external;
});

const shippingFeeAed = computed(() => Number(shippingMethods.value[shippingMethod.value]?.fee || 0));
const shippingFeeSyp = computed(() => aedToSypAmount(shippingFeeAed.value, 'product'));
const giftWrapFeeSyp = computed(() => aedToSypAmount(Number(giftWrapFee.value || 0), 'product'));

const checkoutTotalSyp = computed(() => {
  let total = subtotalSyp.value + shippingFeeSyp.value;
  if (isGift.value && giftWrapping.value) total += giftWrapFeeSyp.value;
  total -= appliedCoupon.value?.discount_syp || 0;
  total -= Number(walletAmountSyp.value || 0) + Number(pointsUsed.value || 0);
  return formatSyp(Math.max(0, total));
});

async function applyCoupon() {
  const code = couponCode.value.trim();
  if (!code) return;
  couponError.value = false;
  couponMsg.value = 'جاري التحقق…';
  try {
    const { data } = await api.get('/v1/coupons/preview', {
      params: { code, subtotal: subtotalAed.value || 1 },
    });
    const discountAed = Number(data.discount || 0);
    appliedCoupon.value = {
      code: data.code || code.toUpperCase(),
      discount: discountAed,
      discount_syp: aedToSypAmount(discountAed, 'product'),
    };
    sessionStorage.setItem('wasla_coupon', appliedCoupon.value.code);
    couponCode.value = appliedCoupon.value.code;
    couponMsg.value = data.name ? `تم تطبيق: ${data.name}` : 'تم تطبيق الكوبون.';
  } catch (e) {
    couponError.value = true;
    const errs = e?.response?.data?.errors;
    couponMsg.value = errs
      ? Object.values(errs).flat().join(' ')
      : 'الكوبون غير صالح.';
    appliedCoupon.value = null;
  }
}

function clearCoupon() {
  appliedCoupon.value = null;
  couponCode.value = '';
  couponMsg.value = '';
  couponError.value = false;
  sessionStorage.removeItem('wasla_coupon');
}

async function loadData() {
  if (!store.authToken) {
    loading.value = false;
    return;
  }
  loading.value = true;
  try {
    await hydrateUser();
    const [cartRes, addressRes, shipRes] = await Promise.all([
      api.get('/cart'),
      api.get('/addresses'),
      api.get('/v1/shipping-methods').catch(() => ({ data: {} })),
    ]);
    const cartData = cartRes.data;
    cartItems.value = Array.isArray(cartData) ? cartData : (cartData.items || []);
    guestExternalItems.value = getGuestCart().filter((i) => i.type === 'external' && !i.saved_for_later);
    addresses.value = addressRes.data;
    shippingMethods.value = shipRes.data?.methods || {
      standard: { label: 'شحن عادي', fee: 0, eta: '2–5 أيام' },
      express: { label: 'توصيل سريع', fee: 25, eta: '24–48 ساعة' },
    };
    giftWrapFee.value = Number(shipRes.data?.gift_wrapping_fee ?? 15);
    if (!shippingMethods.value[shippingMethod.value]) {
      shippingMethod.value = Object.keys(shippingMethods.value)[0] || 'standard';
    }
    if (couponCode.value) {
      await applyCoupon();
    }
    const defaultAddress = addresses.value.find((a) => a.is_default) || addresses.value[0];
    if (defaultAddress) {
      selectedAddressId.value = defaultAddress.id;
    } else {
      formInitial.value = { is_default: true, country: 'سوريا', label_type: 'home', label: 'البيت' };
      formKey.value += 1;
    }
  } catch (e) {
    cartItems.value = [];
  } finally {
    loading.value = false;
  }
}

async function placeOrder() {
  if (!selectedAddress.value) {
    orderError.value = 'أضيفي عنوان التوصيل أولاً.';
    window.scrollTo({ top: 0, behavior: 'smooth' });
    return;
  }
  if (!selectedAddress.value.has_coordinates) {
    orderError.value = 'حدّدي موقع التوصيل على الخريطة أولاً.';
    editAddress(selectedAddress.value);
    return;
  }
  if (!cartItems.value.length && !guestExternalItems.value.length) return;

  const code = transferCode.value.trim();
  const hasFile = !!receiptFile.value;
  if (needsProofBox.value) {
    if (paymentMethod.value === 'sham_cash' && !code) {
      await showProofError('كود شام كاش إلزامي — أدخليه من تطبيق شام كاش.', 'code');
      return;
    }
    if (['al_haram', 'fouad'].includes(paymentMethod.value) && !code && !hasFile) {
      await showProofError('ارفعي صورة الوصل أو أدخلي كود التحويل.', allowsCode.value ? 'code' : 'receipt');
      return;
    }
  }
  placingOrder.value = true;
  orderError.value = '';
  clearProofError();
  try {
    const external_items = guestExternalItems.value.map((item) => ({
      platform_id: item.platform?.id || undefined,
      product_name: item.product_name,
      external_url: item.external_url,
      external_product_id: item.external_product_id || null,
      quantity: item.quantity,
      unit_price: item.unit_price || 0,
      image: item.image || null,
      variant_data: {
        quote: item.quote || null,
        external_product_id: item.external_product_id || null,
        sku: item.sku || item.variant_data?.sku || null,
        color: item.color || item.variant_data?.color || null,
        color_name: item.color_name || item.variant_data?.color_name || null,
        size: item.size || item.variant_data?.size || null,
        size_name: item.size_name || item.variant_data?.size_name || null,
        goods_id: item.goods_id || item.variant_data?.goods_id || null,
        image: item.image || item.variant_data?.image || null,
      },
    }));

    const fd = new FormData();
    fd.append('shipping_address_id', selectedAddressId.value);
    fd.append('payment_method', paymentMethod.value);
    fd.append('shipping_method', shippingMethod.value);
    if (appliedCoupon.value?.code) fd.append('coupon_code', appliedCoupon.value.code);
    if (customerNotes.value.trim()) fd.append('customer_notes', customerNotes.value.trim());
    if (walletAmountSyp.value > 0) fd.append('wallet_amount', String(walletAmountSyp.value));
    if (pointsUsed.value > 0) fd.append('points_used', String(pointsUsed.value));
    fd.append('is_gift', isGift.value ? '1' : '0');
    if (isGift.value) {
      fd.append('gift_wrapping', giftWrapping.value ? '1' : '0');
      if (giftMessage.value) fd.append('gift_message', giftMessage.value);
      if (giftRecipientName.value) fd.append('gift_recipient_name', giftRecipientName.value);
      if (giftRecipientPhone.value) fd.append('gift_recipient_phone', giftRecipientPhone.value);
      if (giftRecipientAddress.value) fd.append('gift_recipient_address', giftRecipientAddress.value);
    }
    if (code) fd.append('transfer_code', code);
    if (receiptFile.value) fd.append('receipt', receiptFile.value);
    fd.append('external_items', JSON.stringify(external_items));

    const { data } = await api.post('/orders', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    });
    const orderIds = (data.orders || [data.order]).filter(Boolean).map((o) => o.id);

    clearGuestExternalItems();
    clearGuestLocalItems();
    sessionStorage.removeItem('wasla_coupon');
    await refreshCartCount();

    window.location.href = `/order-confirmation?orders=${orderIds.join(',')}`;
  } catch (e) {
    orderError.value = e?.response?.data?.message
      || e?.response?.data?.errors && Object.values(e.response.data.errors).flat().join(' ')
      || 'تعذّر تأكيد الطلب. حاولي مرة ثانية.';
  } finally {
    placingOrder.value = false;
  }
}

onMounted(loadData);
</script>

<style scoped>
.checkout-page {
  color: #132f37;
  background: #f4f8f9;
  min-height: 100vh;
}
.checkout-shell { max-width: 1100px; margin: 0 auto; padding: 1.75rem 1.25rem 2.5rem; }
.checkout-shell h1 { margin: 0 0 1rem; color: #0b3d44; font-size: 1.45rem; }
.loading-row, .empty-state { padding: 4rem 0; text-align: center; color: #4d6b72; }
.empty-state a { display: inline-block; margin-top: 1rem; }
.checkout-grid { display: grid; grid-template-columns: 1fr 330px; gap: 1.5rem; align-items: start; }
.checkout-main { display: flex; flex-direction: column; gap: .75rem; min-width: 0; }
.checkout-section {
  background: #fff;
  border-radius: 1rem;
  border: 1px solid rgba(15, 90, 107, 0.07);
  padding: 1rem 1.1rem;
}
.checkout-section h2 { margin: 0 0 .7rem; font-size: 1rem; color: #0b3d44; }
.section-head { display: flex; align-items: center; justify-content: space-between; gap: .5rem; margin-bottom: .7rem; }
.section-head h2 { margin: 0; }
.muted { color: #6b8389; font-size: .88rem; margin: 0 0 .6rem; }
.linkish {
  border: 0; background: transparent; color: #1c7282; font-weight: 800; cursor: pointer;
  font-size: .9rem; text-decoration: none; padding: .2rem;
}

/* Address card */
.addr-card {
  width: 100%; display: flex; align-items: center; gap: .75rem; text-align: right;
  background: #f5fbfc; border: 1.5px solid rgba(28,114,130,.18); border-radius: .9rem;
  padding: .8rem .9rem; cursor: pointer; font: inherit; color: inherit;
  /* Shein-style envelope stripe */
  background-image: repeating-linear-gradient(135deg, #1c7282 0 10px, transparent 10px 16px, #f0a52b 16px 26px, transparent 26px 32px);
  background-size: 100% 3px; background-repeat: no-repeat; background-position: bottom;
}
.addr-pin { color: #1c7282; flex-shrink: 0; display: inline-flex; }
.addr-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: .2rem; }
.addr-top { display: flex; gap: .45rem; align-items: center; flex-wrap: wrap; }
.addr-top strong { font-size: .95rem; }
.addr-phone { color: #4d6b72; font-size: .85rem; }
.addr-line { color: #4d6b72; font-size: .85rem; line-height: 1.5; }
.chev { color: #9aabaf; font-size: 1.4rem; line-height: 1; }
.badge { background: #e8f6f8; color: #1c7282; border-radius: 999px; padding: .08rem .5rem; font-size: .72rem; font-weight: 800; }
.badge.soft { background: #fff4dd; color: #a87400; }
.pin-warning {
  margin-top: .6rem; display: flex; align-items: center; justify-content: space-between; gap: .6rem;
  background: #fff8e8; color: #8a5d00; border-radius: .75rem; padding: .6rem .75rem; font-size: .85rem; font-weight: 700;
}
.pin-line { color: #a87400; font-weight: 700; font-size: .8rem; }

/* Items strip */
.items-strip { display: flex; gap: .55rem; overflow-x: auto; padding-bottom: .2rem; scrollbar-width: none; }
.items-strip::-webkit-scrollbar { display: none; }
.strip-item {
  position: relative; flex: 0 0 74px; height: 96px; border-radius: .6rem; overflow: hidden;
  background: #eef4f5;
}
.strip-item img { width: 100%; height: 100%; object-fit: cover; display: block; }
.qty-chip, .var-chip {
  position: absolute; bottom: 4px; font-size: .7rem; font-weight: 800; border-radius: 999px;
  padding: .05rem .4rem; background: rgba(19,47,55,.78); color: #fff;
}
.qty-chip { left: 4px; }
.var-chip { right: 4px; }

/* Choices (shipping / payment) */
.choice-list { display: flex; flex-direction: column; gap: .5rem; }
.choice {
  display: flex; align-items: center; gap: .7rem; padding: .7rem .8rem;
  border: 1.5px solid rgba(15, 90, 107, 0.13); border-radius: .8rem; cursor: pointer;
  transition: border-color .15s, background .15s;
}
.choice.selected { border-color: #1c7282; background: #f5fbfc; }
.choice input { accent-color: #1c7282; width: 1.05rem; height: 1.05rem; flex-shrink: 0; }
.choice-body { flex: 1; display: flex; flex-direction: column; gap: .15rem; min-width: 0; }
.choice-body strong { font-size: .92rem; }
.choice-body span { color: #4d6b72; font-size: .8rem; line-height: 1.5; }
.choice-price { font-weight: 800; font-size: .88rem; color: #0b3d44; white-space: nowrap; }
.pay-icon {
  width: 40px; height: 40px; border-radius: 10px; flex-shrink: 0;
  object-fit: contain; background: #fff; padding: 3px;
  box-shadow: 0 2px 8px rgba(15, 79, 90, 0.12);
}
.account-hint { color: #1c7282 !important; font-weight: 700; }
.proof-box {
  margin-top: .75rem; padding: .85rem; border-radius: .85rem;
  background: #f7fbfc; border: 1px dashed rgba(28,114,130,.35);
}
.proof-box.has-error { border-color: #c62828; background: #fff5f5; }
.proof-rule { margin: 0 0 .6rem; color: #4d6b72; font-size: .85rem; }
.proof-rule.soft { margin: .6rem 0 0; }
.proof-box label { display: block; margin: .45rem 0 .3rem; font-weight: 700; font-size: .86rem; }
.proof-box label.label-error { color: #c62828; }
.proof-input {
  width: 100%; border: 1.5px solid rgba(28,114,130,.22); border-radius: .7rem;
  padding: .65rem .8rem; box-sizing: border-box; background: #fff; font-size: 1rem;
}
.proof-input.is-invalid {
  border-color: #c62828 !important; background: #fff8f8;
  box-shadow: 0 0 0 3px rgba(198, 40, 40, 0.18); outline: none;
}
.field-error { margin: .5rem 0 0; color: #c62828; font-size: .88rem; font-weight: 700; }
.file-name { margin: .35rem 0 0; color: #1c7282; font-size: .85rem; font-weight: 700; }

/* Folded extras */
.extras { padding: .2rem 1.1rem; }
.extras details { border-bottom: 1px solid #eef4f5; }
.extras details:last-child { border-bottom: 0; }
.extras summary {
  list-style: none; cursor: pointer; display: flex; align-items: center; justify-content: space-between;
  gap: .5rem; padding: .85rem 0; font-weight: 800; font-size: .92rem;
}
.extras summary::-webkit-details-marker { display: none; }
.extras summary::after { content: '‹'; color: #9aabaf; font-size: 1.3rem; line-height: 1; transition: transform .15s; }
.extras details[open] summary::after { transform: rotate(-90deg); }
.extras summary em { font-style: normal; color: #6b8389; font-size: .8rem; margin-inline-start: auto; }
.extras summary em.ok { color: #1c7282; }
.extras details > :not(summary) { margin-bottom: .85rem; }
.coupon-row { display: flex; gap: .4rem; }
.coupon-row input, .wallet-row input, .gift-box input, .gift-box textarea, .notes-area {
  border: 1.5px solid rgba(28,114,130,.22); border-radius: .65rem; padding: .55rem .7rem;
  width: 100%; box-sizing: border-box; font-size: 1rem;
}
.coupon-row input { flex: 1; }
.wallet-row { display: flex; flex-direction: column; gap: .3rem; font-weight: 700; font-size: .86rem; margin-bottom: .55rem; }
.notes-area { resize: vertical; }
.gift-toggle { display: flex; align-items: center; gap: .5rem; font-weight: 800; margin: .3rem 0; cursor: pointer; }
.gift-box { display: flex; flex-direction: column; gap: .55rem; }
.gift-box label { display: flex; flex-direction: column; gap: .25rem; font-weight: 700; font-size: .86rem; }
.hint { margin: .4rem 0 0; font-size: .82rem; }
.hint.err { color: #a82626; }
.hint.okmsg { color: #1c7282; font-weight: 700; }

/* Buttons */
.sm { font-size: .82rem; padding: .45rem .75rem !important; }
.btn {
  display: inline-flex; align-items: center; justify-content: center;
  border-radius: 999px; padding: .65rem 1.15rem; font-weight: 800;
  cursor: pointer; border: 0; text-decoration: none;
  box-sizing: border-box; max-width: 100%; font-family: inherit;
}
.btn-primary { background: #1c7282; color: #fff; }
.btn-primary:disabled { opacity: .55; cursor: not-allowed; }
.btn-secondary { background: #132f37; color: #fff; }
.btn-ghost { background: #fff; color: #1c7282; border: 2px solid #1c7282; }

/* Summary */
.order-summary {
  background: #fff; border-radius: 1rem;
  border: 1px solid rgba(15, 90, 107, 0.07);
  padding: 1.2rem; position: sticky; top: 5.5rem;
  box-sizing: border-box; min-width: 0; max-width: 100%;
}
.order-summary h2 { margin: 0 0 .8rem; font-size: 1rem; }
.summary-vendor { margin-bottom: .9rem; font-size: .84rem; }
.summary-vendor strong { display: block; margin-bottom: .35rem; color: #1c7282; }
.summary-item { display: flex; justify-content: space-between; color: #4d6b72; margin-bottom: .25rem; gap: .5rem; }
.src-tag {
  font-style: normal; font-size: .72rem; font-weight: 800;
  background: #132f37; color: #fff; border-radius: 999px;
  padding: .05rem .4rem; margin-left: .35rem;
}
.summary-row { display: flex; justify-content: space-between; font-size: .9rem; color: #4d6b72; margin-bottom: .35rem; }
.summary-row.discount { color: #c62828; font-weight: 700; }
.total-row {
  font-weight: 800; color: #132f37; font-size: 1.1rem;
  border-top: 1px solid #eef4f5; padding-top: .7rem; margin-top: .5rem;
}
.place-order-btn { width: 100%; margin-top: 1rem; padding: .9rem; display: flex; }
.feedback.error { color: #a82626; margin: .6rem 0 0; font-size: .85rem; font-weight: 700; }

/* Sticky bottom bar (mobile) */
.sticky-bar { display: none; }

/* Bottom sheet */
.sheet-backdrop {
  position: fixed; inset: 0; z-index: 80; background: rgba(10, 30, 36, .45);
  display: flex; align-items: flex-end; justify-content: center;
}
.sheet {
  background: #fff; width: 100%; max-width: 560px; max-height: 88vh;
  border-radius: 1.2rem 1.2rem 0 0; display: flex; flex-direction: column;
  animation: sheet-up .2s ease-out;
}
@keyframes sheet-up { from { transform: translateY(30px); opacity: .6; } to { transform: none; opacity: 1; } }
.sheet-head {
  display: flex; align-items: center; gap: .5rem; padding: .9rem 1rem;
  border-bottom: 1px solid #eef4f5;
}
.sheet-head h3 { margin: 0; flex: 1; font-size: 1rem; text-align: center; }
.sheet-close { border: 0; background: #f1f5f6; width: 2rem; height: 2rem; border-radius: 999px; font-size: 1.3rem; cursor: pointer; line-height: 1; }
.sheet-body { overflow-y: auto; padding: .85rem 1rem calc(1rem + env(safe-area-inset-bottom, 0px)); }
.sheet-addr {
  display: flex; align-items: flex-start; gap: .7rem; padding: .8rem;
  border: 1.5px solid rgba(15, 90, 107, 0.13); border-radius: .85rem; margin-bottom: .55rem; cursor: pointer;
}
.sheet-addr.selected { border-color: #1c7282; background: #f5fbfc; }
.radio-dot {
  width: 1.1rem; height: 1.1rem; border-radius: 999px; border: 2px solid #9aabaf; flex-shrink: 0; margin-top: .15rem;
  box-sizing: border-box;
}
.sheet-addr.selected .radio-dot { border-color: #1c7282; box-shadow: inset 0 0 0 3px #fff; background: #1c7282; }
.add-addr { width: 100%; margin-top: .3rem; }

@media (min-width: 861px) {
  .sheet-backdrop { align-items: center; }
  .sheet { border-radius: 1.2rem; }
}
@media (max-width: 860px) {
  .checkout-shell { padding: 1rem .75rem calc(6.5rem + env(safe-area-inset-bottom, 0px)); }
  .checkout-shell h1 { font-size: 1.2rem; margin-bottom: .75rem; }
  .checkout-grid { grid-template-columns: 1fr; gap: .75rem; }
  .order-summary { position: static; }
  .desktop-only { display: none !important; }
  .sticky-bar {
    display: block; position: fixed; left: 0; right: 0; bottom: 0; z-index: 60;
    background: #fff; box-shadow: 0 -6px 20px rgba(19,47,55,.1);
    padding: .65rem .9rem calc(.65rem + env(safe-area-inset-bottom, 0px));
  }
  .sticky-bar .feedback.error { margin: 0 0 .5rem; }
  .sticky-row { display: flex; align-items: center; gap: .75rem; }
  .sticky-total { flex: 1; display: flex; flex-direction: column; line-height: 1.25; }
  .sticky-total span { font-size: .75rem; color: #6b8389; }
  .sticky-total strong { font-size: 1.15rem; color: #c2410c; }
  .sticky-row .btn { padding: .8rem 1.4rem; font-size: .95rem; }
}
</style>
