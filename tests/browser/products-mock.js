// Mock products data and endpoint handlers for the browser harness.
// Throwaway test infrastructure; not part of the plugin.

const fieldsMock = require('./fields-mock.js');

const TYPES = [
  { value: 'simple', label: 'Simple product' },
  { value: 'variable', label: 'Variable product' },
  { value: 'grouped', label: 'Grouped product' },
  { value: 'external', label: 'External/Affiliate product' },
];

const STATUSES = [
  { value: 'publish', label: 'Published' },
  { value: 'draft', label: 'Draft' },
  { value: 'pending', label: 'Pending Review' },
  { value: 'private', label: 'Private' },
];

const CATEGORIES = [
  { value: '11', label: 'Homeware', depth: 0, count: 12 },
  { value: '12', label: 'Ceramics', depth: 1, count: 7 },
  { value: '13', label: 'Glassware', depth: 1, count: 5 },
  { value: '14', label: 'Textiles', depth: 0, count: 9 },
  { value: '15', label: 'Gifts', depth: 0, count: 4 },
];

const STOCK_STATUSES = [
  { value: 'instock', label: 'In stock' },
  { value: 'outofstock', label: 'Out of stock' },
  { value: 'onbackorder', label: 'On backorder' },
];

const BACKORDERS = [
  { value: 'no', label: 'Do not allow' },
  { value: 'notify', label: 'Allow, but notify customer' },
  { value: 'yes', label: 'Allow' },
];

// Mirrors ProductTypes: which parts of a product each kind has.
const TYPE_PARTS = {
  pricing: ['regularPrice', 'salePrice', 'saleFrom', 'saleTo'],
  stock: ['manageStock', 'stockQuantity', 'backorders', 'lowStockAmount'],
  stockStatus: ['stockStatus'],
  inventory: ['sku', 'soldIndividually'],
};

function typeSupports(type) {
  const inventory = type !== 'grouped';
  const stock = inventory && type !== 'external';
  return {
    pricing: type !== 'variable' && type !== 'grouped',
    inventory,
    stock,
    stockStatus: stock && !['variable', 'grouped', 'external'].includes(type),
  };
}

function typeRefusal(type, field) {
  const supports = typeSupports(type);
  for (const part of Object.keys(TYPE_PARTS)) {
    if (!TYPE_PARTS[part].includes(field) || supports[part]) continue;
    if (part === 'pricing') return type === 'variable' ? "This product's price is set on each of its variations." : "This product's price comes from the products grouped in it.";
    if (part === 'stockStatus' && supports.stock) return "This product's availability is worked out from its variations.";
    if (type === 'external') return 'This product is sold on another website, so it has no stock here.';
    return 'This kind of product does not keep stock or a reference code of its own.';
  }
  return '';
}

const CREATABLE_TYPES = [
  { value: 'simple', label: 'Simple product', description: 'One price and one stock level.', supports: typeSupports('simple') },
  { value: 'variable', label: 'Product with variations', description: 'Comes in options such as size or colour, each with its own price and stock.', supports: typeSupports('variable') },
];

const BLANK = {
  id: 0, type: 'simple', typeLabel: 'Simple product', name: '', status: 'draft',
  shortDescription: '', description: '', regularPrice: '', salePrice: '', saleFrom: '', saleTo: '',
  sku: '', manageStock: false, stockQuantity: '', stockStatus: 'instock', backorders: 'no',
  lowStockAmount: '', soldIndividually: false, categories: [], tags: [],
  imageId: 0, galleryIds: [], gallery: [],
  statusLabel: 'Draft', isOnSale: false, image: null, permalink: '', version: '', updatedAt: '',
  supports: typeSupports('simple'),
  capabilities: { canEdit: true, canDelete: false, canDuplicate: false }, notice: '', variationCount: 0,
};

// Images are inline SVG data urls: the harness needs something that renders in
// a real browser without shipping binary fixtures into the repository.
const PHOTO_SUBJECTS = [
  ['Mug on a windowsill', '#c2410c'], ['Folded linen runner', '#0f766e'],
  ['Stoneware bowl', '#7c3aed'], ['Beeswax candles', '#b45309'],
  ['Glass tumbler', '#0369a1'], ['Woven basket', '#4d7c0f'],
  ['Olive wood board', '#9f1239'], ['Indigo cushion', '#1e40af'],
];

function photoUrl(label, colour) {
  const svg = `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 200 200"><rect width="200" height="200" fill="${colour}"/><text x="100" y="105" fill="#fff" font-family="sans-serif" font-size="14" text-anchor="middle">${label}</text></svg>`;
  return 'data:image/svg+xml;utf8,' + encodeURIComponent(svg);
}

function buildPhotos() {
  return PHOTO_SUBJECTS.map(([label, colour], index) => {
    const url = photoUrl(label, colour);
    return {
      id: 900 + index,
      url,
      preview: url,
      full: url,
      alt: index % 3 === 0 ? label : '',
      title: label,
      filename: label.toLowerCase().replace(/[^a-z0-9]+/g, '-') + '.jpg',
      mime: 'image/jpeg',
      width: 200,
      height: 200,
      uploaded: '2026-09-01T09:00:00+00:00',
      // Mirrors MediaPresenter: whether this person may describe it. Every
      // other photo was uploaded by somebody else and is theirs to change.
      canEdit: index % 2 === 0,
    };
  });
}

// Custom fields, as an administrator would have approved them: an allow-list
// with a label and a type each, never an enumeration of whatever meta a
// product happens to carry.
// The store's shared attribute vocabulary, as wc_get_attribute_taxonomies
// would report it. Values are term slugs, which is what a variation stores.
const VOCABULARY = [
  { id: 7, name: 'pa_colour', label: 'Colour', options: [
    { value: 'indigo', label: 'Indigo' }, { value: 'saffron', label: 'Saffron' }, { value: 'moss', label: 'Moss' },
  ] },
  { id: 8, name: 'pa_size', label: 'Size', options: [
    { value: 'small', label: 'Small' }, { value: 'large', label: 'Large' },
  ] },
];

const CUSTOM_SECTIONS = [
  { id: 'product_details', label: 'Product Details', order: 10 },
  { id: 'artisan', label: 'Artisan Information', order: 20 },
];

const CUSTOM_FIELDS = [
  { key: 'material', label: 'Material', type: 'text', section: 'product_details', scope: 'product', description: '', placeholder: 'Stoneware, linen…', required: false, readonly: false, order: 10, options: [], editable: true },
  { key: 'care', label: 'Care instructions', type: 'textarea', section: 'product_details', scope: 'product', description: 'Shown on the product page.', placeholder: '', required: false, readonly: false, order: 20, options: [], editable: true },
  { key: 'batch', label: 'Batch number', type: 'number', section: 'artisan', scope: 'product', description: '', placeholder: '', required: false, readonly: false, order: 30, options: [], editable: true, validation: { min: 1 } },
  { key: 'maker', label: 'Made by', type: 'select', section: 'artisan', scope: 'product', description: '', placeholder: '', required: false, readonly: false, order: 40, editable: true,
    options: [ { value: 'anna', label: 'Anna' }, { value: 'ravi', label: 'Ravi' }, { value: 'mei', label: 'Mei' } ] },
  { key: 'handmade', label: 'Handmade', type: 'toggle', section: 'artisan', scope: 'product', description: 'Tick if this was made by hand.', placeholder: '', required: false, readonly: false, order: 50, options: [], editable: true },
  { key: 'certified', label: 'Certification reference', type: 'text', section: 'artisan', scope: 'product', description: 'Set by the certifying body.', placeholder: '', required: false, readonly: true, order: 60, options: [], editable: false },
];

const NAMES = [
  'Hand-thrown ceramic mug', 'Linen table runner', 'Stoneware serving bowl', 'Beeswax candle set',
  'Recycled glass tumbler', 'Woven storage basket', 'Olive wood board', 'Indigo cushion cover',
  'Copper measuring spoons', 'Rye linen apron', 'Speckled dinner plate', 'Brass picture hook',
  'Terracotta planter', 'Waffle hand towel', 'Oak salad servers', 'Smoked glass vase',
  'Wool throw blanket', 'Enamel milk jug', 'Rattan tray', 'Marble pestle and mortar',
  'Stitched leather coaster', 'Cotton dish cloth', 'Ash wood spatula', 'Seagrass doormat',
  'Porcelain butter dish',
];

function buildProducts() {
  return NAMES.map((name, index) => {
    const id = 100 + index;
    const type = index % 11 === 3 ? 'variable' : index % 17 === 5 ? 'grouped' : 'simple';
    const status = index % 9 === 4 ? 'draft' : index % 13 === 7 ? 'pending' : 'publish';
    const managed = index % 3 !== 0;
    const quantity = managed ? (index % 7 === 0 ? 0 : index % 5 === 1 ? 2 : 10 + index) : null;
    const stockStatus = quantity === 0 ? 'outofstock' : index % 19 === 6 ? 'onbackorder' : 'instock';
    const regular = 8 + index * 1.5;
    const onSale = index % 6 === 2;

    return {
      id,
      name,
      slug: name.toLowerCase().replace(/[^a-z0-9]+/g, '-'),
      type,
      typeLabel: (TYPES.find(t => t.value === type) || {}).label,
      status,
      statusLabel: (STATUSES.find(s => s.value === status) || {}).label,
      shortDescription: `A short note about the ${name.toLowerCase()}.`,
      /*
       * One product in the fixture has a description built by a page builder.
       * That is the case the description editor must decline to touch, and it
       * only exists in the tests if it exists in the catalogue.
       */
      description: index === 4
        ? `<div class="elementor-widget" data-id="7fa2"><div class="elementor-text-editor"><p>The full description of the ${name.toLowerCase()}.</p></div></div>`
        : `<p>The full description of the ${name.toLowerCase()}.</p>`,
      regularPrice: regular.toFixed(2),
      salePrice: onSale ? (regular * 0.8).toFixed(2) : '',
      saleFrom: onSale && index % 12 === 2 ? '2026-09-01' : '',
      saleTo: onSale && index % 12 === 2 ? '2026-09-30' : '',
      sku: `WS-${String(id).padStart(4, '0')}`,
      manageStock: managed,
      stockQuantity: managed ? String(quantity) : '',
      stockStatus,
      backorders: 'no',
      lowStockAmount: '',
      soldIndividually: index % 10 === 0,
      categories: [Number(CATEGORIES[index % CATEGORIES.length].value)],
      tags: index % 4 === 0 ? ['new'] : index % 4 === 1 ? ['linen', 'summer'] : [],
      isOnSale: onSale,
      // Every third product ships with photographs so the editor has both
      // states to show and the tests have both to assert.
      imageId: index % 3 === 0 ? 900 + (index % 8) : 0,
      galleryIds: index % 3 === 0 ? [900 + ((index + 1) % 8), 900 + ((index + 2) % 8)] : [],
      image: null,
      permalink: `http://localhost:${process.env.KZSM_PORT || 8765}/product/${id}/`,
      version: String(1700000000 + index) + ':' + (managed ? String(quantity) : 'n'),
      priceOutOfDate: index === 1,
      updatedAt: `2026-09-${String(1 + (index % 22)).padStart(2, '0')}T10:00:00+00:00`,
      supports: typeSupports(type),
      capabilities: { canEdit: true, canDelete: index !== 0, canDuplicate: type === 'simple' },
      notice: type === 'variable' ? 'hasOptions' : type === 'simple' ? '' : 'otherType',
    };
  });
}

// Attributes and variations, keyed by product id. Only the variable products
// in the fixture have any, which is what a real catalogue looks like.
function buildAttributes() {
  return {
    103: [
      { id: 7, name: 'pa_colour', label: 'Colour', taxonomy: true, position: 0, visible: true, variation: true,
        options: [ { value: 'indigo', label: 'Indigo' }, { value: 'saffron', label: 'Saffron' } ] },
      { id: 0, name: 'Finish', label: 'Finish', taxonomy: false, position: 1, visible: true, variation: false,
        options: [ { value: 'Matte', label: 'Matte' } ] },
    ],
    // Oak salad servers count their stock on the product itself, which
    // WooCommerce allows for a product with variations.
    114: [
      { id: 8, name: 'pa_size', label: 'Size', taxonomy: true, position: 0, visible: true, variation: true,
        options: [ { value: 'small', label: 'Small' }, { value: 'large', label: 'Large' } ] },
    ],
  };
}

function buildVariations() {
  return {
    103: [
      variationRecord(9001, 103, { pa_colour: 'indigo' }, 'Colour: Indigo', '24.00'),
      variationRecord(9002, 103, { pa_colour: 'saffron' }, 'Colour: Saffron', '26.00'),
    ],
    // One draws on the product's stock; the other counts its own.
    114: [
      variationRecord(9011, 114, { pa_size: 'small' }, 'Size: Small', '18.00'),
      variationRecord(9012, 114, { pa_size: 'large' }, 'Size: Large', '22.00', { manageStock: true, stockQuantity: '4' }),
    ],
  };
}

function variationRecord(id, parentId, attributes, summary, price, stock = {}) {
  return {
    id, parentId, enabled: true, sku: `WS-${id}`, regularPrice: price, salePrice: '',
    saleFrom: '', saleTo: '', manageStock: false, stockQuantity: '', stockStatus: 'instock',
    backorders: 'no', lowStockAmount: '', description: '', imageId: 0, attributes,
    name: `Variation ${id}`, summary, image: null, isOnSale: false, activePrice: Number(price),
    version: `170000${id}:${stock.stockQuantity || 'n'}`, stockFromParent: false,
    customFields: [], customFieldSections: [], customFieldValues: {}, customFieldMedia: {},
    ...stock,
  };
}

// Mirrors VariationPresenter: the variation's own stock values, and whether
// its product counts stock, in which case it draws on the product's number
// whenever it does not count its own.
function presentVariation(v) {
  const owner = products.find(p => p.id === v.parentId);
  return { ...v, stockFromParent: Boolean(owner && owner.manageStock) };
}

// Mirrors Validator::STOCK_MIN and STOCK_MAX, shared by every screen.
const STOCK_QUANTITY_MESSAGE = 'Please enter a whole number from -1,000,000 to 100,000,000.';

function isStockQuantity(value) {
  const raw = String(value).trim();
  return /^-?\d+$/.test(raw) && Number(raw) >= -1000000 && Number(raw) <= 100000000;
}

// Mirrors ProductTypes::stock_refusals: stock sent to an item that does not
// count any is refused, with the reason, unless the same request turns
// counting on.
function stockRefusals(target, owner, body) {
  const counts = 'manageStock' in body ? Boolean(body.manageStock) : Boolean(target.manageStock);
  const refusals = {};
  if (counts) return refusals;
  const fromProduct = Boolean(owner && owner !== target && owner.manageStock);
  const keys = fromProduct ? ['stockQuantity', 'backorders', 'stockStatus'] : ['stockQuantity', 'backorders', 'lowStockAmount'];
  keys.forEach(key => {
    if (key in body) {
      refusals[key] = fromProduct
        ? "This item's stock is counted on the product. Change it there."
        : 'Turn on stock counting for this item first.';
    }
  });
  return refusals;
}

// Mirrors WC_Product_Variable::sync(): saving or selling a variation saves its
// product too, which moves the product's version on.
function touchVersion(record) {
  const time = Number(String(record.version).split(':')[0]);
  record.version = String(time + 1) + ':' + (record.manageStock && record.stockQuantity !== '' ? String(record.stockQuantity) : 'n');
}

const DISCOUNT_TYPES = [
  { value: 'percent', label: 'Percentage discount' },
  { value: 'fixed_cart', label: 'Fixed cart discount' },
  { value: 'fixed_product', label: 'Fixed product discount' },
];

const COUPON_BLANK = {
  id: 0, code: '', description: '', discountType: 'percent', amount: '', expiresOn: '',
  freeShipping: false, individualUse: false, excludeSaleItems: false,
  minimumAmount: '', maximumAmount: '', usageLimit: 0, usageLimitPerUser: 0,
  limitUsageToXItems: '', products: [], excludedProducts: [], categories: [],
  excludedCategories: [], emailRestrictions: [], typeLabel: 'Percentage discount',
  usageCount: 0, isExpired: false, isUsedUp: false, version: '',
  productNames: [], excludedProductNames: [],
  capabilities: { canEdit: true, canDelete: false },
};

function buildCoupons() {
  const rows = [
    ['summer20', 'percent', '20', '', 12, 0],
    ['welcome5', 'fixed_cart', '5.00', '', 3, 10],
    ['spring10', 'percent', '10', '2026-03-31', 40, 0],
    ['vip', 'fixed_cart', '25.00', '', 5, 5],
    ['freeship', 'percent', '0', '', 0, 0],
  ];

  return rows.map(([code, discountType, amount, expiresOn, usageCount, usageLimit], index) => ({
    ...COUPON_BLANK,
    id: 7000 + index,
    code,
    discountType,
    typeLabel: (DISCOUNT_TYPES.find(t => t.value === discountType) || {}).label,
    amount,
    expiresOn,
    usageCount,
    usageLimit,
    // Mirrors CouponPresenter: two different reasons a code stops working.
    isExpired: Boolean(expiresOn) && expiresOn < '2026-09-22',
    isUsedUp: usageLimit > 0 && usageCount >= usageLimit,
    freeShipping: code === 'freeship',
    description: index === 0 ? 'Summer sale, ends when stock runs out.' : '',
    version: `170000${7000 + index}:${usageCount}`,
    capabilities: { canEdit: true, canDelete: index !== 0 },
  }));
}

const ORDER_STATUSES = [
  { value: 'pending', label: 'Pending payment' },
  { value: 'processing', label: 'Processing' },
  { value: 'on-hold', label: 'On hold' },
  { value: 'completed', label: 'Completed' },
  { value: 'cancelled', label: 'Cancelled' },
  { value: 'refunded', label: 'Refunded' },
  { value: 'failed', label: 'Failed' },
];

// The five the portal will set. Refunded and failed are filtered out on the
// server, so the fixture has to agree or the screen would offer them.
const SETTABLE = ['pending', 'processing', 'on-hold', 'completed', 'cancelled'];
const REDUCES_STOCK = ['processing', 'on-hold', 'completed'];
const RESTORES_STOCK = ['pending', 'cancelled'];

const CUSTOMERS = [
  ['Aisha Rahman', 'aisha@example.com'], ['Tom Okafor', 'tom@example.com'],
  ['Marta Silva', 'marta@example.com'], ['Jae-won Park', 'jaewon@example.com'],
  ['Elena Rossi', 'elena@example.com'], ['Samuel Adeyemi', 'samuel@example.com'],
];

/**
 * Customers, worked out from the orders rather than invented beside them.
 *
 * On a real store these figures come from the tables WooCommerce keeps, which
 * are built from the orders. Deriving them here the same way is what stops the
 * harness agreeing with itself about a total the real thing would disagree
 * with.
 */
/** One order, in the shape every list of orders uses. */
function toOrderRow(o) {
  return {
    id: o.id, number: o.number, status: o.status, statusLabel: o.statusLabel,
    customer: o.customer, createdAt: o.createdAt, total: o.total,
    currency: o.currency, itemCount: o.itemCount, isPaid: o.isPaid,
  };
}

function buildCustomerRows() {
  const byEmail = new Map();

  orders.forEach(order => {
    const held = byEmail.get(order.email) || {
      id: 0, name: order.customer, email: order.email,
      place: 'Bristol, United Kingdom', orders: 0, spent: 0, averageSpend: 0,
      lastOrderAt: '', isGuest: false,
    };

    held.orders += 1;
    held.spent += order.total;
    held.lastOrderAt = !held.lastOrderAt || order.createdAt > held.lastOrderAt ? order.createdAt : held.lastOrderAt;

    byEmail.set(order.email, held);
  });

  return Array.from(byEmail.values()).map((held, index) => ({
    ...held,
    id: 8000 + index,
    // Every third one checked out without making an account, which is what a
    // real shop's list looks like.
    isGuest: index % 3 === 0,
    spent: Number(held.spent.toFixed(2)),
    averageSpend: Number((held.spent / held.orders).toFixed(2)),
  }));
}

function buildOrders() {
  return Array.from({ length: 14 }, (_, index) => {
    const id = 5000 + index;
    const [customer, email] = CUSTOMERS[index % CUSTOMERS.length];
    const status = ['processing', 'completed', 'pending', 'on-hold', 'completed', 'cancelled'][index % 6];
    const total = 24.5 + index * 7.25;
    const day = String(1 + (index % 26)).padStart(2, '0');

    return {
      id,
      number: String(id),
      status,
      statusLabel: (ORDER_STATUSES.find(s => s.value === status) || {}).label,
      customer,
      email,
      phone: '+44 7700 900' + String(100 + index),
      createdAt: `2026-09-${day}T11:${String(index * 3 % 60).padStart(2, '0')}:00+00:00`,
      paidAt: status === 'pending' ? '' : `2026-09-${day}T11:05:00+00:00`,
      total,
      currency: 'GBP',
      itemCount: 1 + (index % 3),
      isPaid: status !== 'pending',
      needsPayment: status === 'pending',
      paymentMethod: index % 3 === 0 ? 'Card' : 'Bank transfer',
      customerNote: index % 5 === 0 ? 'Please leave with a neighbour.' : '',
      version: `170000${id}:${status}`,
      editUrl: '',
      billing: { name: customer, formatted: `${customer}\n12 Mill Lane\nBristol\nBS1 4ST\nUnited Kingdom` },
      shipping: { name: customer, formatted: `${customer}\n12 Mill Lane\nBristol\nBS1 4ST\nUnited Kingdom` },
      items: Array.from({ length: 1 + (index % 3) }, (_, line) => ({
        id: id * 10 + line,
        name: NAMES[(index + line) % NAMES.length],
        quantity: 1 + (line % 2),
        total: 12.5 + line * 6,
        sku: `WS-${String(100 + index + line).padStart(4, '0')}`,
        productId: 100 + ((index + line) % 25),
        image: null,
      })),
      totals: { subtotal: total - 4.95, discount: index % 7 === 0 ? 5 : 0, shipping: 4.95, tax: 0, total, refunded: 0 },
      notes: index % 4 === 0
        ? [{ id: id * 100, author: 'Sarah', content: 'Packed and ready to go.', customer: false, createdAt: `2026-09-${day}T12:00:00+00:00` }]
        : [],
    };
  });
}

function withTransitions(order) {
  return {
    ...order,
    transitions: SETTABLE.map(value => ({
      value,
      label: (ORDER_STATUSES.find(s => s.value === value) || {}).label,
      current: order.status === value,
      reducesStock: REDUCES_STOCK.includes(value),
      restoresStock: RESTORES_STOCK.includes(value),
    })),
  };
}

let products = buildProducts();
let orders = buildOrders();
let coupons = buildCoupons();
let nextCouponId = 7100;
let attributes = buildAttributes();
let variations = buildVariations();

// Every body the create endpoint received, so a test can see what was sent.
let createdLog = [];
let nextVariationId = 9100;
let photos = buildPhotos();
fieldsMock.useLibrary(() => photos);
let nextId = 500;
let nextPhotoId = 950;

// Mirrors ProductPresenter: the stored ids are what a save writes, and the
// resolved records are what the editor renders. Sending only one of the two
// would let the client quietly depend on the wrong one.
function customValuesFor(p) {
  return {
    material: p.customFieldValues?.material ?? 'Stoneware',
    care: p.customFieldValues?.care ?? '',
    batch: p.customFieldValues?.batch ?? '',
    maker: p.customFieldValues?.maker ?? '',
    handmade: p.customFieldValues?.handmade ?? false,
    certified: p.customFieldValues?.certified ?? 'CERT-001',
  };
}

// Mirrors FieldValues::validate: only approved, editable fields; a new
// product is checked in full, so a required field left out is caught.
function customFieldErrors(submitted, isNew) {
  const bad = {};
  Object.keys(submitted || {}).forEach(key => {
    const definition = CUSTOM_FIELDS.find(f => f.key === key);
    if (!definition || definition.editable === false) return;
    const value = submitted[key];
    if (definition.required && (value === '' || value === null || (Array.isArray(value) && !value.length))) bad[key] = 'Please fill this in.';
    if (definition.type === 'number' && value !== '' && Number(value) < 1) bad[key] = 'Please enter 1 or more.';
  });
  if (isNew) {
    CUSTOM_FIELDS.forEach(definition => {
      if (definition.required && definition.editable !== false && !(definition.key in (submitted || {}))) bad[definition.key] = 'Please fill this in.';
    });
  }
  return bad;
}

// A value the harness uses to make storing a custom field fail, so the
// all-or-nothing path can be exercised: nothing is written when it appears.
const FAILING_VALUE = '__cannot_store__';

function customWriteFails(submitted) {
  return Object.values(submitted || {}).some(v => v === FAILING_VALUE);
}

function withPhotos(p) {
  return {
    ...p,
    variationCount: (variations[p.id] || []).length,
    attributes: attributes[p.id] || [],
    customFields: CUSTOM_FIELDS,
    customFieldSections: CUSTOM_SECTIONS,
    customFieldValues: customValuesFor(p),
    customFieldMedia: {},
    // A suite's own custom fields, when it installed some, replace the set above.
    ...(fieldsMock.active() ? fieldsMock.recordFields(p.id, 'product') : {}),
    image: photos.find(photo => photo.id === p.imageId) || null,
    gallery: (p.galleryIds || []).map(id => photos.find(photo => photo.id === id)).filter(Boolean),
  };
}

// Mirrors InventoryPresenter: a product holds stock on this screen when it
// counts its own, or when it is a kind whose availability is set by hand. A
// variation drawing on its product's stock holds none of its own.
function toStockRow(p) {
  const kids = (variations[p.id] || []).map(v => ({
    id: v.id, parentId: p.id, name: v.summary, sku: v.sku, enabled: v.enabled,
    holdsStock: Boolean(v.manageStock) || !p.manageStock,
    stock: stockOf(v.manageStock || !p.manageStock ? v : { ...v, stockQuantity: p.stockQuantity, backorders: p.backorders, manageStock: false }),
    version: v.version, canEdit: true,
  }));
  const supports = typeSupports(p.type);
  const holds = p.manageStock ? supports.stock : supports.stockStatus;
  const note = holds ? ''
    : p.type === 'variable' ? (kids.length ? 'variations' : 'noVariations')
    : ['external', 'grouped'].includes(p.type) ? p.type : 'none';

  return {
    id: p.id, name: p.name, sku: p.sku, type: p.type, typeLabel: p.typeLabel,
    status: p.status, image: p.image,
    holdsStock: holds,
    stockNote: note,
    stock: stockOf(p),
    version: p.version, canEdit: true, variations: kids,
  };
}

// Mirrors InventoryWriter::validate: what the kind of product owns, then who
// counts the item's stock, each refused with its reason.
function inventoryRefusals(target, owner, item) {
  const refusals = {};
  if (target === owner) {
    ['manageStock', 'stockQuantity', 'stockStatus', 'lowStockAmount'].forEach(key => {
      const reason = key in item ? typeRefusal(owner.type, key) : '';
      if (reason) refusals[key] = reason;
    });
  }
  const delegated = stockRefusals(target, owner, item);
  Object.keys(delegated).forEach(key => { if (!refusals[key]) refusals[key] = delegated[key]; });
  return refusals;
}

function stockOf(record) {
  const quantity = record.stockQuantity === '' ? null : Number(record.stockQuantity);

  return {
    managed: Boolean(record.manageStock),
    quantity: record.stockQuantity === '' ? '' : String(record.stockQuantity),
    status: record.stockStatus,
    statusLabel: (STOCK_STATUSES.find(s => s.value === record.stockStatus) || {}).label,
    backorders: record.backorders || 'no',
    lowStockAmount: record.lowStockAmount || '',
    isLow: Boolean(record.manageStock) && record.stockStatus === 'instock'
      && quantity !== null && quantity > 0 && quantity <= 2,
  };
}

function matchesStockFilter(entry, filter) {
  if (filter === 'lowstock') return entry.stock.isLow;
  if (filter === 'untracked') return entry.stock.quantity === '';
  return entry.stock.status === filter;
}

// Mirrors Validator::to_price: a decimal comma is read as a point, and the
// value is stored the way WooCommerce stores it. Null when it is not an amount.
function couponAmount(value) {
  const raw = String(value ?? '').trim().replace(',', '.');
  if (raw === '' || Number.isNaN(Number(raw)) || Number(raw) < 0) return null;
  return String(Number(raw));
}

// Mirrors CouponWriter: a duplicate code is refused, because WooCommerce
// resolves a clash by date and the older coupon silently stops working. The
// percentage ceiling applies to the kind and amount the coupon ends up with,
// even when only the kind was sent. A restriction list takes only products
// (or variations) and product categories, apart from entries the coupon
// already has.
function validateCoupon(body, ownId) {
  const errors = {};
  const own = coupons.find(c => c.id === ownId) || {};
  const code = String(body.code ?? '').trim().toLowerCase();

  if ('code' in body || !ownId) {
    if (!code) {
      errors.code = 'Please give this coupon a code for customers to type.';
    } else if (coupons.some(c => c.code === code && c.id !== ownId)) {
      errors.code = 'Another coupon already uses that code. Codes have to be unique, or only the newest one works.';
    }
  }

  if ('amount' in body && couponAmount(body.amount) === null) {
    errors.amount = 'Please enter the amount to take off, as a number.';
  } else if ('amount' in body || 'discountType' in body) {
    const type = body.discountType ?? own.discountType;
    const amount = 'amount' in body ? couponAmount(body.amount) : own.amount;
    if (type === 'percent' && Number(amount) > 100) {
      errors.amount = 'A percentage cannot be more than 100.';
    }
  }

  const isProduct = (id) => products.some(p => p.id === id)
    || Object.values(variations).some(list => list.some(v => v.id === id));
  const isCategory = (id) => CATEGORIES.some(c => Number(c.value) === id);
  const lists = {
    products: [isProduct, 'One of these is not a product in your store. Please choose from the list.'],
    excludedProducts: [isProduct, 'One of these is not a product in your store. Please choose from the list.'],
    categories: [isCategory, 'One of these is not a product category in your store. Please choose from the list.'],
    excludedCategories: [isCategory, 'One of these is not a product category in your store. Please choose from the list.'],
  };

  Object.keys(lists).forEach((key) => {
    if (!(key in body)) return;
    const [valid, message] = lists[key];
    const stored = (own[key] || []).map(Number);
    if ((body[key] || []).map(Number).some(id => !stored.includes(id) && !valid(id))) {
      errors[key] = message;
    }
  });

  return errors;
}

function signatureOf(combination, sets) {
  return sets.map(set => `${set.name}=${combination[set.name] || ''}`).sort().join('|');
}

function toRow(p) {
  const min = p.isOnSale && p.salePrice ? Number(p.salePrice) : Number(p.regularPrice) || null;
  const max = p.type === 'variable' ? Number(p.regularPrice) * 2 : min;
  const quantity = p.stockQuantity === '' ? null : Number(p.stockQuantity);

  return {
    id: p.id, name: p.name, sku: p.sku, type: p.type, typeLabel: p.typeLabel,
    status: p.status, statusLabel: p.statusLabel, image: p.image,
    price: { min, max, regular: Number(p.regularPrice) || null, sale: p.salePrice ? Number(p.salePrice) : null, isOnSale: p.isOnSale },
    stock: {
      managed: p.manageStock, quantity, status: p.stockStatus,
      statusLabel: (STOCK_STATUSES.find(s => s.value === p.stockStatus) || {}).label,
      isLow: p.manageStock && p.stockStatus === 'instock' && quantity !== null && quantity > 0 && quantity <= 2,
    },
    updatedAt: p.updatedAt, permalink: p.permalink,
    canEdit: p.capabilities.canEdit, canDelete: p.capabilities.canDelete, canDuplicate: Boolean(p.capabilities.canDuplicate),
    version: p.version,
  };
}

// ---------------------------------------------------------------------------
// Reporting fixtures.
//
// The real plugin reads WooCommerce's order statistics; there is no WooCommerce
// here, so the shape of that data is reproduced deterministically instead. Every
// figure below is a pure function of the date, so the same range always returns
// the same numbers and a browser check can assert on them.
// ---------------------------------------------------------------------------

// A fixed "now", so the fixtures do not drift as the calendar moves.
const REPORT_NOW = { year: 2026, month: 9, day: 22, hour: 15, minute: 0 };

// How busy the shop is through the day, hour by hour.
const HOUR_WEIGHTS = [0, 0, 0, 0, 0, 1, 2, 4, 6, 8, 9, 10, 10, 9, 8, 8, 7, 6, 5, 4, 3, 2, 1, 0];

const REPORT_PRODUCTS = [
  { id: 101, name: 'Hand-thrown ceramic mug', sku: 'HTC-MUG', itemsSold: 412, netRevenue: 7134.8, orders: 296 },
  { id: 102, name: 'Linen table runner', sku: 'LTR-NAT', itemsSold: 96, netRevenue: 5244.0, orders: 88 },
  { id: 103, name: 'Beeswax candle set', sku: 'BWC-SET', itemsSold: 260, netRevenue: 3510.5, orders: 174 },
  { id: 104, name: 'Woven storage basket', sku: 'WSB-LRG', itemsSold: 61, netRevenue: 2989.4, orders: 58 },
  { id: 105, name: 'Recycled glass tumbler', sku: 'RGT-06', itemsSold: 318, netRevenue: 2226.0, orders: 121 },
  { id: 0, name: 'Summer picnic blanket (no longer in your store)', sku: '', itemsSold: 44, netRevenue: 1188.0, orders: 41, deleted: true },
];

function reportHash(key) {
  let h = 2166136261;
  for (let i = 0; i < key.length; i += 1) {
    h ^= key.charCodeAt(i);
    h = Math.imul(h, 16777619) >>> 0;
  }
  return h;
}

function utc(year, month, day, hour = 0, minute = 0, second = 0) {
  return Date.UTC(year, month - 1, day, hour, minute, second);
}

// The fixtures keep to UTC. The real plugin stamps each interval with the
// store's own offset, which the browser then renders in; here the two are the
// same, so a day in the fixture is the day the chart labels.
function stamp(ms) {
  return new Date(ms).toISOString().replace(/\.\d{3}Z$/, '+00:00');
}

function dayKey(ms) {
  const d = new Date(ms);
  const pad = (n) => String(n).padStart(2, '0');
  return `${d.getUTCFullYear()}-${pad(d.getUTCMonth() + 1)}-${pad(d.getUTCDate())}`;
}

// One hour of trading. Everything else is a sum of these.
function hourCell(ms) {
  const hour = new Date(ms).getUTCHours();
  const weight = HOUR_WEIGHTS[hour];

  if (weight === 0) return { netRevenue: 0, orders: 0, itemsSold: 0 };

  // A shop that is slowly growing, so a period genuinely compares against the
  // one before it and the comparison on screen is worth asserting on.
  const trend = Math.max(0.2, 1 + Math.floor((ms - Date.UTC(2026, 0, 1)) / 86400000) / 400);
  const h = reportHash(dayKey(ms) + ':' + hour);
  const netRevenue = Math.round(weight * (240 + (h % 900)) * trend) / 100;
  const orders = Math.max(1, Math.round(netRevenue / 58));

  return { netRevenue, orders, itemsSold: orders * 2 + (h % 3) };
}

function sumCells(startMs, endMs) {
  const totals = { netRevenue: 0, orders: 0, itemsSold: 0 };

  for (let ms = Math.floor(startMs / 3600000) * 3600000; ms <= endMs; ms += 3600000) {
    if (ms < startMs) continue;
    const cell = hourCell(ms);
    totals.netRevenue += cell.netRevenue;
    totals.orders += cell.orders;
    totals.itemsSold += cell.itemsSold;
  }

  totals.netRevenue = Math.round(totals.netRevenue * 100) / 100;

  return totals;
}

// Mirrors DateRange on the server: which instants a named period covers, and
// how the chart is grouped.
function reportRange(query) {
  const now = utc(REPORT_NOW.year, REPORT_NOW.month, REPORT_NOW.day, REPORT_NOW.hour, REPORT_NOW.minute);
  const midnight = utc(REPORT_NOW.year, REPORT_NOW.month, REPORT_NOW.day);
  const id = query.get('range') || 'last_30_days';
  const day = 86400000;

  if (id === 'custom') {
    const from = query.get('from') || '';
    const to = query.get('to') || '';
    if (!/^\d{4}-\d{2}-\d{2}$/.test(from) || !/^\d{4}-\d{2}-\d{2}$/.test(to) || from > to) return null;
    return finishRange('custom', Date.parse(from + 'T00:00:00Z'), Date.parse(to + 'T23:59:59Z'));
  }

  switch (id) {
    case 'today': return finishRange(id, midnight, now);
    case 'yesterday': return finishRange(id, midnight - day, midnight - 1000);
    case 'last_7_days': return finishRange(id, midnight - 6 * day, now);
    case 'this_month': return finishRange(id, utc(REPORT_NOW.year, REPORT_NOW.month, 1), now);
    case 'last_month': return finishRange(id, utc(REPORT_NOW.year, REPORT_NOW.month - 1, 1), utc(REPORT_NOW.year, REPORT_NOW.month, 1) - 1000);
    case 'this_year': return finishRange(id, utc(REPORT_NOW.year, 1, 1), now);
    default: return finishRange('last_30_days', midnight - 29 * day, now);
  }
}

function finishRange(id, startMs, endMs) {
  const days = Math.max(1, Math.ceil((endMs - startMs + 1000) / 86400000));
  const interval = days <= 2 ? 'hour' : days <= 95 ? 'day' : days <= 800 ? 'week' : 'month';

  return { id, startMs, endMs, days, interval };
}

function previousRange(range) {
  const length = range.endMs - range.startMs;
  return { id: 'previous', startMs: range.startMs - 1000 - length, endMs: range.startMs - 1000, interval: range.interval };
}

function rangePayload(range) {
  return {
    id: range.id,
    from: dayKey(range.startMs),
    to: dayKey(range.endMs),
    start: stamp(range.startMs),
    end: stamp(range.endMs),
  };
}

function reportPoints(range) {
  const points = [];
  const step = range.interval === 'hour' ? 3600000 : 86400000;
  const group = range.interval === 'week' ? 7 : range.interval === 'month' ? 30 : 1;

  for (let ms = range.startMs; ms <= range.endMs; ms += step * group) {
    const end = Math.min(range.endMs, ms + step * group - 1000);
    const cell = sumCells(ms, end);
    points.push({ start: stamp(ms), end: stamp(end), ...cell });
  }

  return points;
}

function reportTotals(range) {
  const cells = sumCells(range.startMs, range.endMs);
  const net = cells.netRevenue;
  const coupons = Math.round(net * 6) / 100;
  const refunds = Math.round(net * 2) / 100;
  const taxes = Math.round(net * 20) / 100;
  const shipping = Math.round(cells.orders * 495) / 100;

  return {
    netRevenue: net,
    grossSales: Math.round((net + coupons + refunds) * 100) / 100,
    totalSales: Math.round((net + taxes + shipping) * 100) / 100,
    coupons,
    refunds,
    taxes,
    shipping,
    orders: cells.orders,
    itemsSold: cells.itemsSold,
    averageOrder: cells.orders > 0 ? net / cells.orders : null,
  };
}

function reportChange(current, previous) {
  const change = {};

  ['netRevenue', 'orders', 'itemsSold', 'averageOrder'].forEach((key) => {
    const now = current ? current[key] : null;
    const before = previous ? previous[key] : null;

    if (typeof now !== 'number' || typeof before !== 'number' || Math.abs(before) < 0.005) {
      change[key] = null;
      return;
    }

    change[key] = Math.round(((now - before) / Math.abs(before)) * 1000) / 10;
  });

  return change;
}

function reportBreakdown(totals) {
  return [
    { key: 'grossSales', value: totals.grossSales, sign: '' },
    { key: 'coupons', value: totals.coupons, sign: '-' },
    { key: 'refunds', value: totals.refunds, sign: '-' },
    { key: 'netRevenue', value: totals.netRevenue, sign: '=' },
    { key: 'taxes', value: totals.taxes, sign: '+' },
    { key: 'shipping', value: totals.shipping, sign: '+' },
    { key: 'totalSales', value: totals.totalSales, sign: '=' },
  ];
}

function reportTopProducts(query) {
  const by = query.get('products_by') === 'items_sold' ? 'itemsSold' : 'netRevenue';
  const limit = Math.min(20, Math.max(1, Number(query.get('products') || 8)));

  return REPORT_PRODUCTS.slice()
    .sort((a, b) => b[by] - a[by])
    .slice(0, limit)
    .map((row) => ({
      id: row.deleted ? 0 : row.id,
      name: row.name,
      sku: row.sku,
      image: null,
      itemsSold: row.itemsSold,
      netRevenue: row.netRevenue,
      orders: row.orders,
      available: !row.deleted,
      canEdit: !row.deleted,
    }));
}

function handle(method, path, query, body) {
  const fields = fieldsMock.handle(method, path, query, body);

  if (fields) return fields;

  if (path === 'reports' || path === 'reports/products') {
    const range = reportRange(query);

    if (!range) {
      return { status: 400, payload: { code: 'kzsm_invalid_date_range', message: 'Please choose a start date and an end date, with the start first.', data: { status: 400 } } };
    }

    if (path === 'reports/products') {
      return { status: 200, payload: { data: reportTopProducts(query) } };
    }

    const comparison = previousRange(range);
    const totals = reportTotals(range);
    const previous = reportTotals(comparison);

    return { status: 200, payload: { data: {
      range: rangePayload(range),
      comparison: rangePayload(comparison),
      interval: range.interval,
      // Mirrors ReportsPresenter: WooCommerce's own default, date paid.
      dateBasis: 'paid',
      totals,
      previous,
      change: reportChange(totals, previous),
      breakdown: reportBreakdown(totals),
      points: reportPoints(range),
      topProducts: reportTopProducts(query),
      topProductsBy: query.get('products_by') === 'items_sold' ? 'items_sold' : 'net_revenue',
      availability: { ready: true, importing: false, pending: 0 },
    }, meta: { generatedAt: '2026-09-22T15:00:00+00:00' } } };
  }

  // Test-only: what the create endpoint was sent.
  if (path === '__created') {
    return { status: 200, payload: { data: createdLog } };
  }

  if (path === 'products/options') {
    return { status: 200, payload: { data: {
      statuses: STATUSES, editableStatuses: STATUSES, types: TYPES,
      categories: CATEGORIES, categoriesTruncated: false,
      stock: [
        { value: 'instock', label: 'In stock' }, { value: 'lowstock', label: 'Low stock' },
        { value: 'outofstock', label: 'Out of stock' }, { value: 'onbackorder', label: 'On backorder' },
      ],
      attributeVocabulary: VOCABULARY,
      stockStatuses: STOCK_STATUSES, backorders: BACKORDERS,
      // Mirrors get_options: a new product starts with its custom fields.
      blank: { ...BLANK, customFields: CUSTOM_FIELDS, customFieldSections: CUSTOM_SECTIONS, customFieldValues: { ...customValuesFor({}), material: '', certified: '' }, customFieldMedia: {},
        ...(fieldsMock.active() ? fieldsMock.recordFields(0, 'product') : {}) },
      creatableTypes: CREATABLE_TYPES, typeParts: TYPE_PARTS,
    } } };
  }

  if (path === 'products' && method === 'GET') {
    let rows = filterProducts(query);

    const orderby = query.get('orderby') || 'modified';
    const dir = (query.get('order') || 'desc') === 'asc' ? 1 : -1;
    rows.sort((a, b) => {
      let av, bv;
      if (orderby === 'title') { av = a.name; bv = b.name; }
      else if (orderby === 'price') {
        // Mirrors WooCommerce: ascending sorts on wc_product_meta_lookup.min_price
        // and descending on max_price, both of which hold the ACTIVE price, so a
        // product on sale sorts by what customers actually pay. Sorting the mock
        // by the regular price would let a real bug here hide.
        const active = (p) => (p.isOnSale && p.salePrice ? Number(p.salePrice) : Number(p.regularPrice));
        const max = (p) => (p.type === 'variable' ? Number(p.regularPrice) * 2 : active(p));
        av = dir === 1 ? active(a) : max(a);
        bv = dir === 1 ? active(b) : max(b);
      }
      else if (orderby === 'stock') {
        // Mirrors the SQL: unmanaged stock is NULL and sorts first ascending.
        av = a.stockQuantity === '' ? -Infinity : Number(a.stockQuantity);
        bv = b.stockQuantity === '' ? -Infinity : Number(b.stockQuantity);
      }
      else { av = a.updatedAt; bv = b.updatedAt; }
      return av < bv ? -dir : av > bv ? dir : 0;
    });

    const perPage = Number(query.get('per_page') || 20);
    const total = rows.length;

    // Mirrors ProductQuery::run(): a request for a page past the end falls
    // back to the first page rather than serving nothing, so removing the last
    // row of the last page leaves the person with a list, not an empty state.
    let page = Number(query.get('page') || 1);
    let slice = rows.slice((page - 1) * perPage, page * perPage);

    if (slice.length === 0 && page > 1) {
      page = 1;
      slice = rows.slice(0, perPage);
    }

    return { status: 200, payload: {
      data: slice.map(toRow),
      meta: { pagination: { page, perPage, total, totalPages: Math.ceil(total / perPage) } },
    } };
  }

  const single = path.match(/^products\/(\d+)$/);

  if (single) {
    const id = Number(single[1]);
    const index = products.findIndex(p => p.id === id);

    if (index === -1) {
      return { status: 404, payload: { code: 'kzsm_product_not_found', message: 'We could not find that product.', data: { status: 404 } } };
    }

    if (method === 'GET') return { status: 200, payload: { data: withPhotos(products[index]) } };

    if (method === 'PATCH' || method === 'PUT') {
      if (body.version && body.version !== products[index].version) {
        return { status: 409, payload: { code: 'kzsm_product_conflict', message: 'This product was changed somewhere else while you were editing it.', data: { status: 409 } } };
      }

      // Mirrors ProductsController::check_before_writing: every problem at
      // once, the product's under `fields` and custom fields' apart.
      const errors = {};
      if ('name' in body && !String(body.name).trim()) errors.name = 'Please give this product a name.';
      if ('regularPrice' in body && body.regularPrice !== '' && Number.isNaN(Number(body.regularPrice))) errors.regularPrice = 'Please enter a number.';
      if ('salePrice' in body && body.salePrice !== '' && Number(body.salePrice) >= Number(body.regularPrice ?? products[index].regularPrice)) {
        errors.salePrice = 'The sale price must be lower than the regular price.';
      }
      Object.keys(body).forEach(key => {
        const refusal = typeRefusal(products[index].type, key);
        if (refusal) errors[key] = refusal;
      });
      const bad = fieldsMock.active() ? {} : customFieldErrors(body.customFields, false);
      if (Object.keys(errors).length || Object.keys(bad).length) {
        return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors, customFields: bad } } };
      }

      if (fieldsMock.active() && body.customFields) {
        const saved = fieldsMock.save(products[index].id, 'product', body.customFields);
        if (Object.keys(saved.errors).length) {
          return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: {}, customFields: saved.errors } } };
        }
      }

      // All or nothing: a custom field that cannot be stored stops the save.
      if (customWriteFails(body.customFields)) {
        const failing = Object.keys(body.customFields).find(k => body.customFields[k] === FAILING_VALUE);
        return { status: 500, payload: { code: 'kzsm_product_not_saved', message: 'Nothing was saved, because some of the extra details could not be stored. Please try again.', data: { status: 500, customFields: { [failing]: 'That field could not be saved.' } } } };
      }

      const updated = { ...products[index] };
      Object.keys(body).forEach(key => { if (key !== 'version' && key !== 'customFields') updated[key] = body[key]; });

      if (body.customFields && !fieldsMock.active()) {
        const stored = { ...customValuesFor(products[index]) };
        Object.keys(body.customFields).forEach(key => {
          const definition = CUSTOM_FIELDS.find(f => f.key === key);
          // A read-only field is never written, whatever the browser sent.
          if (!definition || definition.editable === false) return;
          // Mirrors FieldSanitizer: a number is stored in its plain form, so
          // 3.50 comes back as 3.5.
          stored[key] = definition.type === 'number' && body.customFields[key] !== '' && Number.isFinite(Number(body.customFields[key]))
            ? String(Number(body.customFields[key]))
            : body.customFields[key];
        });
        updated.customFieldValues = stored;
      }
      updated.statusLabel = (STATUSES.find(s => s.value === updated.status) || {}).label;
      // A version is "time:stock", so it moves on the way the server moves
      // it. Adding one to the whole string made it NaN after the first save,
      // and from then on the mock could not tell a stale save from a fresh one.
      touchVersion(updated);
      updated.updatedAt = '2026-09-22T12:00:00+00:00';
      products[index] = updated;

      return { status: 200, payload: { data: withPhotos(updated) } };
    }

    if (method === 'DELETE') {
      products.splice(index, 1);
      return { status: 200, payload: { data: { id, trashed: true } } };
    }
  }

  const dup = path.match(/^products\/(\d+)\/duplicate$/);

  if (dup && method === 'POST') {
    const source = products.find(p => p.id === Number(dup[1]));
    if (!source) return { status: 404, payload: { code: 'kzsm_product_not_found', message: 'We could not find that product.', data: { status: 404 } } };
    // Mirrors ProductWriter::duplicate: only a simple product is copied.
    if (source.type !== 'simple') return { status: 422, payload: { code: 'kzsm_product_not_copyable', message: 'Only simple products can be copied here. Products with variations, and other kinds of product, can be copied in the WordPress admin.', data: { status: 422 } } };
    const copy = { ...source, id: nextId++, name: `${source.name} (Copy)`, status: 'draft', statusLabel: 'Draft', sku: `${source.sku}-1` };
    products.unshift(copy);
    return { status: 200, payload: { data: copy } };
  }

  if (path === 'products' && method === 'POST') {
    const errors = {};
    // Mirrors ProductWriter::create: the kind is chosen once, from two.
    const type = Object.prototype.hasOwnProperty.call(body, 'type') ? (typeof body.type === 'string' ? body.type : '') : 'simple';
    if (!['simple', 'variable'].includes(type)) errors.type = 'Please choose one of the listed kinds of product.';
    Object.keys(body).forEach(key => {
      const refusal = typeRefusal(type, key);
      if (refusal) errors[key] = refusal;
    });
    if (!String(body.name || '').trim()) errors.name = 'Please give this product a name.';
    createdLog.push(body);
    const bad = fieldsMock.active() ? fieldsMock.check(0, 'product', body.customFields, true).errors : customFieldErrors(body.customFields, true);
    if (Object.keys(errors).length || Object.keys(bad).length) {
      return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors, customFields: bad } } };
    }
    // Mirrors abandon_new_product: the draft made a moment ago is removed.
    if (customWriteFails(body.customFields)) {
      const failing = Object.keys(body.customFields).find(k => body.customFields[k] === FAILING_VALUE);
      return { status: 500, payload: { code: 'kzsm_product_not_created', message: 'Nothing was saved, because some of the extra details could not be stored. Please try again.', data: { status: 500, customFields: { [failing]: 'That field could not be saved.' } } } };
    }
    const { type: _ignored, customFields: submittedCustom, ...fields } = body;
    const created = {
      ...BLANK, ...fields, id: nextId++, type,
      typeLabel: type === 'variable' ? 'Variable product' : 'Simple product',
      supports: typeSupports(type),
      notice: type === 'variable' ? 'hasOptions' : '',
      capabilities: { canEdit: true, canDelete: true, canDuplicate: type === 'simple' },
      version: '1700000999', updatedAt: '2026-09-22T12:00:00+00:00', permalink: `http://localhost:${process.env.KZSM_PORT || 8765}/product/new/`,
    };
    created.statusLabel = (STATUSES.find(s => s.value === created.status) || {}).label;
    if (submittedCustom) created.customFieldValues = { ...customValuesFor({}), ...submittedCustom };
    if (fieldsMock.active()) fieldsMock.save(created.id, 'product', submittedCustom || {}, true);
    products.unshift(created);
    attributes[created.id] = [];
    variations[created.id] = [];
    return { status: 200, payload: { data: withPhotos(created) } };
  }

  const attributeRoute = path.match(/^products\/(\d+)\/attributes$/);

  if (attributeRoute) {
    const id = Number(attributeRoute[1]);
    // Mirrors AttributePresenter::version: a fingerprint of what is stored.
    const attributeVersion = () => JSON.stringify((attributes[id] || []).map(a => [a.name, a.options.map(o => o.value), a.visible, a.variation]));

    if (method === 'GET') {
      return { status: 200, payload: { data: { attributes: attributes[id] || [], vocabulary: VOCABULARY, version: attributeVersion() } } };
    }

    if (method === 'PATCH' || method === 'PUT') {
      const submitted = Array.isArray(body.attributes) ? body.attributes : [];

      // Mirrors VariationsController::update_attributes: a list read before
      // somebody else changed it would remove what they added.
      if (typeof body.version === 'string' && body.version !== '' && body.version !== attributeVersion()) {
        return { status: 409, payload: { code: 'kzsm_attributes_conflict',
          message: 'The options for this product were changed somewhere else while you were editing them. Reload the page to see them, then make your changes again.',
          data: { status: 409 } } };
      }

      // Mirrors AttributeWriter: an option set the variations are built from
      // cannot be taken away or switched off for variations.
      const inUse = new Set();
      (variations[id] || []).forEach(v => Object.keys(v.attributes).forEach(k => {
        if (v.attributes[k]) inUse.add(k);
      }));

      const blocked = (attributes[id] || [])
        .filter(existing => existing.variation && inUse.has(existing.name))
        .filter(existing => {
          const kept = submitted.find(entry => entry.name === existing.name);
          return !kept || !kept.variation;
        })
        .map(existing => existing.label);

      if (blocked.length) {
        return { status: 409, payload: { code: 'kzsm_attribute_in_use',
          message: `The options for ${blocked.join(', ')} are still being used by this product's variations. Delete those variations first, or leave the options in place.`,
          data: { status: 409 } } };
      }

      // Mirrors AttributeWriter: a shared set only takes values the store has.
      const fields = {};
      submitted.forEach(entry => {
        const shared = VOCABULARY.find(v => v.name === entry.name);
        if (!shared) return;
        (entry.options || []).forEach(value => {
          if (!shared.options.some(o => o.value === value)) {
            fields.attributes = `“${value}” is not one of the values this option set offers.`;
          }
        });
      });

      if (Object.keys(fields).length) {
        return { status: 422, payload: { code: 'kzsm_invalid_attributes', message: 'Please check the options and try again.', data: { status: 422, fields } } };
      }

      attributes[id] = submitted.map((entry, position) => {
        const shared = VOCABULARY.find(v => v.name === entry.name);
        return {
          id: shared ? shared.id : 0,
          name: entry.name,
          label: shared ? shared.label : entry.name,
          taxonomy: Boolean(shared),
          position,
          visible: Boolean(entry.visible),
          variation: Boolean(entry.variation),
          options: (entry.options || []).map(value => {
            const known = shared && shared.options.find(o => o.value === value);
            return known ? { ...known } : { value, label: value };
          }),
        };
      });

      return { status: 200, payload: { data: { attributes: attributes[id], vocabulary: VOCABULARY, version: attributeVersion() } } };
    }
  }

  const generateRoute = path.match(/^products\/(\d+)\/variations\/generate$/);

  if (generateRoute && method === 'POST') {
    const id = Number(generateRoute[1]);
    const sets = (attributes[id] || []).filter(a => a.variation && a.options.length);

    if (!sets.length) {
      return { status: 400, payload: { code: 'kzsm_no_variation_attributes',
        message: 'Mark at least one option set as “used for variations”, and give it some values, before creating variations.',
        data: { status: 400 } } };
    }

    let combinations = [{}];
    sets.forEach(set => {
      const next = [];
      combinations.forEach(c => set.options.forEach(o => next.push({ ...c, [set.name]: o.value })));
      combinations = next;
    });

    const existingKeys = new Set((variations[id] || []).map(v => signatureOf(v.attributes, sets)));
    let created = 0;

    combinations.forEach(combination => {
      if (existingKeys.has(signatureOf(combination, sets))) return;
      const summary = sets.map(set => {
        const option = set.options.find(o => o.value === combination[set.name]);
        return `${set.label}: ${option ? option.label : combination[set.name]}`;
      }).join(', ');
      variations[id] = variations[id] || [];
      variations[id].push(variationRecord(nextVariationId++, id, combination, summary, '0.00'));
      created += 1;
    });

    return { status: 200, payload: { data: { created, existing: combinations.length - created } } };
  }

  const variationRoute = path.match(/^products\/(\d+)\/variations(?:\/(\d+))?$/);

  if (variationRoute) {
    const id = Number(variationRoute[1]);
    const variationId = variationRoute[2] ? Number(variationRoute[2]) : 0;
    const list = variations[id] || [];

    if (!variationId && method === 'GET') {
      return { status: 200, payload: {
        data: list.map(v => (fieldsMock.active() ? { ...presentVariation(v), ...fieldsMock.recordFields(v.id, 'variation') } : presentVariation(v))),
        meta: { attributes: attributes[id] || [], blank: {}, limits: { maxVariations: 200, maxGenerated: 100 } },
      } };
    }

    if (variationId) {
      const index = list.findIndex(v => v.id === variationId);

      if (index === -1) {
        return { status: 404, payload: { code: 'kzsm_variation_not_found', message: 'We could not find that variation.', data: { status: 404 } } };
      }

      if (method === 'PATCH' || method === 'PUT') {
        if (body.version && body.version !== list[index].version) {
          return { status: 409, payload: { code: 'kzsm_variation_conflict',
            message: 'This variation was changed somewhere else while you were editing it. Reload to see the current values.',
            data: { status: 409 } } };
        }

        const errors = stockRefusals(list[index], products.find(p => p.id === id), body);
        const regular = 'regularPrice' in body ? body.regularPrice : list[index].regularPrice;
        if ('salePrice' in body && body.salePrice !== '' && Number(body.salePrice) >= Number(regular)) {
          errors.salePrice = 'The sale price must be lower than the regular price.';
        }
        const customErrors = fieldsMock.active() && body.customFields ? fieldsMock.save(variationId, 'variation', body.customFields).errors : {};
        if (Object.keys(errors).length || Object.keys(customErrors).length) {
          return { status: 422, payload: { code: 'kzsm_invalid_variation', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors, customFields: customErrors } } };
        }

        const updated = { ...list[index] };
        Object.keys(body).forEach(key => { if (key !== 'version' && key !== 'customFields') updated[key] = body[key]; });
        // Mirrors VariationWriter: named attributes are laid over the stored
        // ones; only an explicit empty value means "any".
        if (body.attributes && typeof body.attributes === 'object') updated.attributes = { ...list[index].attributes, ...body.attributes };
        // Mirrors WC_Product::validate_props(): a variation that counts
        // nothing keeps no quantity.
        if (!updated.manageStock) { updated.stockQuantity = ''; updated.backorders = 'no'; }
        touchVersion(updated);
        list[index] = updated;
        const owner = products.find(p => p.id === id);
        if (owner) touchVersion(owner);

        return { status: 200, payload: { data: fieldsMock.active() ? { ...presentVariation(updated), ...fieldsMock.recordFields(variationId, 'variation') } : presentVariation(updated) } };
      }

      if (method === 'DELETE') {
        list.splice(index, 1);
        return { status: 200, payload: { data: { id: variationId, deleted: true } } };
      }
    }
  }

  if (path === 'coupons/options' && method === 'GET') {
    return { status: 200, payload: { data: {
      discountTypes: DISCOUNT_TYPES,
      blank: COUPON_BLANK,
      limits: { maxList: 100, maxEmails: 50 },
    } } };
  }

  if (path === 'coupons' && method === 'GET') {
    const search = String(query.get('search') || '').toLowerCase();
    const filter = String(query.get('filter') || 'all');
    const orderby = String(query.get('orderby') || 'date');
    const dir = String(query.get('order') || 'desc') === 'asc' ? 1 : -1;

    let rows = coupons.slice();

    if (search) rows = rows.filter(c => c.code.includes(search));
    if (filter === 'expired') rows = rows.filter(c => c.isExpired);
    if (filter === 'active') rows = rows.filter(c => !c.isExpired);

    rows.sort((a, b) => {
      if (orderby === 'code') return a.code.localeCompare(b.code) * dir;
      if (orderby === 'usage') return (a.usageCount - b.usageCount) * dir;
      if (orderby === 'expires') return String(a.expiresOn).localeCompare(String(b.expiresOn)) * dir;
      return (a.id - b.id) * dir;
    });

    const perPage = Number(query.get('per_page') || 20);
    let page = Number(query.get('page') || 1);
    let slice = rows.slice((page - 1) * perPage, page * perPage);

    if (slice.length === 0 && page > 1) { page = 1; slice = rows.slice(0, perPage); }

    return { status: 200, payload: {
      data: slice,
      meta: { pagination: { page, perPage, total: rows.length } },
    } };
  }

  if (path === 'coupons' && method === 'POST') {
    const errors = validateCoupon(body, 0);
    if (Object.keys(errors).length) {
      return { status: 422, payload: { code: 'kzsm_invalid_coupon', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors } } };
    }

    const created = { ...COUPON_BLANK, ...body, id: nextCouponId++, version: '1700009999:0' };
    // Mirrors WooCommerce: every code is stored in lower case.
    created.code = String(created.code).toLowerCase();
    if ('amount' in body) created.amount = couponAmount(body.amount);
    created.typeLabel = (DISCOUNT_TYPES.find(t => t.value === created.discountType) || {}).label;
    created.capabilities = { canEdit: true, canDelete: true };
    coupons.unshift(created);

    return { status: 201, payload: { data: created } };
  }

  const couponRoute = path.match(/^coupons\/(\d+)$/);

  if (couponRoute) {
    const index = coupons.findIndex(c => c.id === Number(couponRoute[1]));
    if (index === -1) return { status: 404, payload: { code: 'kzsm_coupon_not_found', message: 'We could not find that coupon.', data: { status: 404 } } };

    if (method === 'GET') return { status: 200, payload: { data: coupons[index] } };

    if (method === 'PATCH' || method === 'PUT') {
      if (body.version && body.version !== coupons[index].version) {
        return { status: 409, payload: { code: 'kzsm_coupon_conflict',
          message: 'This coupon changed while you were editing it. Reload to see the current values.',
          data: { status: 409 } } };
      }

      const errors = validateCoupon(body, coupons[index].id);
      if (Object.keys(errors).length) {
        return { status: 422, payload: { code: 'kzsm_invalid_coupon', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors } } };
      }

      const updated = { ...coupons[index] };
      Object.keys(body).forEach(key => { if (key !== 'version') updated[key] = body[key]; });
      if ('code' in body) updated.code = String(body.code).toLowerCase();
      if ('amount' in body) updated.amount = couponAmount(body.amount);
      updated.typeLabel = (DISCOUNT_TYPES.find(t => t.value === updated.discountType) || {}).label;
      // Mirrors CouponPresenter::product_names: a list of {id, name}, in the
      // coupon's order, leaving out products that no longer exist.
      const namesFor = (ids) => (ids || []).map(id => products.find(p => p.id === Number(id))).filter(Boolean).map(p => ({ id: p.id, name: p.name }));
      updated.productNames = namesFor(updated.products);
      updated.excludedProductNames = namesFor(updated.excludedProducts);
      updated.version = `${Number(String(updated.version).split(':')[0]) + 1}:${updated.usageCount}`;
      coupons[index] = updated;

      return { status: 200, payload: { data: updated } };
    }

    if (method === 'DELETE') {
      const id = coupons[index].id;
      coupons.splice(index, 1);
      return { status: 200, payload: { data: { id, trashed: true } } };
    }
  }

  if (path === 'orders/options' && method === 'GET') {
    return { status: 200, payload: { data: { statuses: ORDER_STATUSES, settable: SETTABLE } } };
  }

  if (path === 'orders' && method === 'GET') {
    const search = String(query.get('search') || '').toLowerCase();
    const status = String(query.get('status') || '');
    const from = String(query.get('from') || '');
    const to = String(query.get('to') || '');
    const orderby = String(query.get('orderby') || 'date');
    const dir = String(query.get('order') || 'desc') === 'asc' ? 1 : -1;

    let rows = orders.slice();

    if (search) {
      rows = rows.filter(o => o.number.includes(search)
        || o.customer.toLowerCase().includes(search)
        || o.email.toLowerCase().includes(search));
    }
    if (status) rows = rows.filter(o => o.status === status);
    if (from) rows = rows.filter(o => o.createdAt.slice(0, 10) >= from);
    if (to) rows = rows.filter(o => o.createdAt.slice(0, 10) <= to);

    rows.sort((a, b) => {
      if (orderby === 'total') return (a.total - b.total) * dir;
      if (orderby === 'status') return a.status.localeCompare(b.status) * dir;
      return a.createdAt.localeCompare(b.createdAt) * dir;
    });

    const perPage = Number(query.get('per_page') || 20);
    let page = Number(query.get('page') || 1);
    let slice = rows.slice((page - 1) * perPage, page * perPage);

    if (slice.length === 0 && page > 1) { page = 1; slice = rows.slice(0, perPage); }

    return { status: 200, payload: {
      data: slice.map(toOrderRow),
      meta: { pagination: { page, perPage, total: rows.length }, truncated: false, searchCap: 500 },
    } };
  }

  const noteRoute = path.match(/^orders\/(\d+)\/notes$/);

  if (noteRoute && method === 'POST') {
    const order = orders.find(o => o.id === Number(noteRoute[1]));
    if (!order) return { status: 404, payload: { code: 'kzsm_order_not_found', message: 'We could not find that order.', data: { status: 404 } } };

    const text = String(body.note || '').trim();
    if (!text) {
      return { status: 400, payload: { code: 'kzsm_empty_note', message: 'Please write something before adding a note.', data: { status: 400 } } };
    }

    order.notes.unshift({
      id: Date.now(), author: 'Sarah', content: text,
      customer: Boolean(body.customer), createdAt: '2026-09-22T13:00:00+00:00',
    });

    return { status: 201, payload: { data: withTransitions(order) } };
  }

  const orderRoute = path.match(/^orders\/(\d+)$/);

  if (orderRoute) {
    const order = orders.find(o => o.id === Number(orderRoute[1]));
    if (!order) return { status: 404, payload: { code: 'kzsm_order_not_found', message: 'We could not find that order.', data: { status: 404 } } };

    if (method === 'GET') return { status: 200, payload: { data: withTransitions(order) } };

    if (method === 'PATCH' || method === 'PUT') {
      if (body.version && body.version !== order.version) {
        return { status: 409, payload: { code: 'kzsm_order_conflict',
          message: 'This order changed while you were looking at it. Reload to see where it is now.',
          data: { status: 409 } } };
      }

      const next = String(body.status || '');

      // Mirrors OrderWriter: refunded and failed are not the portal's to set.
      if (!SETTABLE.includes(next)) {
        return { status: 400, payload: { code: 'kzsm_invalid_order_status',
          message: 'That is not a status this portal can set.', data: { status: 400 } } };
      }

      order.status = next;
      order.statusLabel = (ORDER_STATUSES.find(s => s.value === next) || {}).label;
      order.version = `${Number(order.version.split(':')[0]) + 1}:${next}`;

      return { status: 200, payload: { data: withTransitions(order) } };
    }
  }

  if (path === 'inventory/options' && method === 'GET') {
    return { status: 200, payload: { data: {
      stockStatuses: STOCK_STATUSES,
      filters: [
        { value: 'all', label: 'Everything' },
        { value: 'lowstock', label: 'Running low' },
        { value: 'outofstock', label: 'Out of stock' },
        { value: 'onbackorder', label: 'On backorder' },
        { value: 'instock', label: 'In stock' },
        { value: 'untracked', label: 'Not counted' },
      ],
    } } };
  }

  if (path === 'inventory' && method === 'GET') {
    const search = String(query.get('search') || '').toLowerCase();
    const filter = String(query.get('filter') || 'all');
    const orderby = String(query.get('orderby') || 'title');
    const order = String(query.get('order') || 'asc') === 'desc' ? -1 : 1;

    let rows = products.map(toStockRow);

    if (search) {
      rows = rows.filter(r => r.name.toLowerCase().includes(search)
        || r.sku.toLowerCase().includes(search)
        || r.variations.some(v => v.sku.toLowerCase().includes(search)));
    }

    // Mirrors InventoryQuery: the filter matches the product or any of its
    // variations, because a variable product usually holds no quantity of its
    // own. "Not counted" leaves out a product whose variations are counted and
    // a variation drawing on its product's count.
    if (filter === 'untracked') {
      rows = rows.filter(r => r.stock.quantity === ''
        && (r.variations.length === 0 || r.variations.some(v => v.stock.quantity === '')));
    } else if (filter !== 'all') {
      rows = rows.filter(r => [r, ...r.variations].some(entry => matchesStockFilter(entry, filter)));
    }

    rows.sort((a, b) => {
      if (orderby === 'stock') {
        const av = a.stock.quantity === '' ? -Infinity : Number(a.stock.quantity);
        const bv = b.stock.quantity === '' ? -Infinity : Number(b.stock.quantity);
        return av < bv ? -order : av > bv ? order : 0;
      }
      return a.name.localeCompare(b.name) * order;
    });

    const perPage = Number(query.get('per_page') || 20);
    let page = Number(query.get('page') || 1);
    let slice = rows.slice((page - 1) * perPage, page * perPage);

    if (slice.length === 0 && page > 1) { page = 1; slice = rows.slice(0, perPage); }

    return { status: 200, payload: {
      data: slice,
      meta: { pagination: { page, perPage, total: rows.length } },
    } };
  }

  if (path === 'customers' && method === 'GET') {
    const search = String(query.get('search') || '').toLowerCase();
    const orderby = String(query.get('orderby') || 'spent');
    const direction = String(query.get('order') || 'desc') === 'asc' ? 1 : -1;
    const perPage = Number(query.get('per_page') || 20);
    const page = Number(query.get('page') || 1);

    let rows = buildCustomerRows();

    if (search) {
      rows = rows.filter(row =>
        row.name.toLowerCase().includes(search) || row.email.toLowerCase().includes(search));
    }

    const key = { spent: 'spent', orders: 'orders', last: 'lastOrderAt', name: 'name' }[orderby] || 'spent';

    rows.sort((a, b) => {
      if (typeof a[key] === 'string') return direction * String(a[key]).localeCompare(String(b[key]));
      return direction * ((a[key] || 0) - (b[key] || 0));
    });

    return { status: 200, payload: {
      data: rows.slice((page - 1) * perPage, page * perPage),
      meta: { pagination: { page, perPage, total: rows.length } },
    } };
  }

  const customerRoute = path.match(/^customers\/(\d+)$/);

  if (customerRoute && method === 'GET') {
    const id = Number(customerRoute[1]);
    const row = buildCustomerRows().find(c => c.id === id);

    if (!row) {
      return { status: 404, payload: { code: 'kzsm_customer_not_found', message: 'We could not find that customer.', data: { status: 404 } } };
    }

    return { status: 200, payload: { data: {
      ...row,
      country: 'United Kingdom',
      firstOrderAt: '2026-09-01T11:00:00+00:00',
      orderList: orders.filter(o => o.email === row.email).map(toOrderRow),
    } } };
  }

/** The list's own filtering, shared so the export cannot drift from it. */
function filterProducts(query) {
  let rows = products.slice();
  const search = (query.get('search') || '').toLowerCase();

  // Mirrors ProductQuery::search_condition: a variation's code finds its product.
  if (search) rows = rows.filter(p => p.name.toLowerCase().includes(search) || p.sku.toLowerCase().includes(search)
    || (variations[p.id] || []).some(v => v.sku.toLowerCase().includes(search)));
  if (query.get('status')) rows = rows.filter(p => p.status === query.get('status'));
  if (query.get('type')) rows = rows.filter(p => p.type === query.get('type'));
  if (query.get('category')) rows = rows.filter(p => p.categories.includes(Number(query.get('category'))));

  const stock = query.get('stock');
  if (stock === 'outofstock') rows = rows.filter(p => p.stockStatus === 'outofstock');
  if (stock === 'onbackorder') rows = rows.filter(p => p.stockStatus === 'onbackorder');
  if (stock === 'instock') rows = rows.filter(p => p.stockStatus === 'instock');
  if (stock === 'lowstock') rows = rows.filter(p => toRow(p).stock.isLow);

  return rows;
}

  if (path === 'products/export' && method === 'GET') {
    // The same filtering the list does, so what is exported is what is listed.
    const rows = filterProducts(query).map(p => ({
      sku: p.sku, name: p.name, type: p.type, status: p.status,
      regularPrice: p.regularPrice, salePrice: p.salePrice,
      manageStock: p.manageStock ? 'yes' : 'no',
      stockQuantity: p.manageStock ? String(p.stockQuantity) : '',
      stockStatus: p.stockStatus,
      categories: p.categories.map(id => (CATEGORIES.find(c => Number(c.value) === id) || {}).label).filter(Boolean).join(', '),
      tags: (p.tags || []).join(', '),
      updatedAt: p.updatedAt,
    }));

    return { status: 200, payload: {
      data: rows,
      meta: {
        columns: ['sku','name','type','status','regularPrice','salePrice','manageStock','stockQuantity','stockStatus','categories','tags','updatedAt'],
        truncated: false,
        maxRows: 5000,
      },
    } };
  }

  if (path === 'products/import' && method === 'POST') {
    const rows = Array.isArray(body.rows) ? body.rows : [];
    const apply = Boolean(body.apply);

    if (rows.length === 0) {
      return { status: 400, payload: { code: 'kzsm_nothing_to_import', message: 'That file had no rows in it.', data: { status: 400 } } };
    }

    const IMPORTABLE = ['regularPrice', 'salePrice', 'stockQuantity', 'status'];
    const out = [];
    let willChange = 0;
    let problems = 0;

    rows.forEach((row, index) => {
      const sku = String(row.sku || '').trim();
      const entry = { line: index + 1, sku, name: '', changes: {}, problem: '', note: '' };

      if (!sku) {
        entry.problem = 'This row has no product code, so there is nothing to match it to.';
        problems += 1;
        out.push(entry);
        return;
      }

      const product = products.find(p => p.sku === sku);

      // Mirrors ProductExport: a variation's code is recognised as one.
      if (!product && Object.values(variations).some(list => list.some(v => v.sku === sku))) {
        entry.problem = "That code belongs to one option of a product. Change its stock on the Inventory screen or the product's variations.";
        problems += 1;
        out.push(entry);
        return;
      }

      if (!product) {
        entry.problem = 'No product on this store has that code. Nothing was created — this importer only updates products that already exist.';
        problems += 1;
        out.push(entry);
        return;
      }

      entry.name = product.name;

      const current = {
        regularPrice: String(product.regularPrice),
        salePrice: String(product.salePrice),
        stockQuantity: product.manageStock ? String(product.stockQuantity) : '',
        status: String(product.status),
      };

      IMPORTABLE.forEach(field => {
        if (!(field in row)) return;
        const value = String(row[field]).trim();
        if (value === current[field]) return;
        entry.changes[field] = { from: current[field], to: value };
      });

      // Mirrors ProductExport: every part of the row left out says so in the
      // one note, and a reason shared by two columns is said once.
      const notes = [];

      // A quantity means nothing on a product that is not counting stock, so
      // it is refused rather than applied and reported as done.
      if (entry.changes.stockQuantity && !product.manageStock) {
        delete entry.changes.stockQuantity;
        notes.push('This product is not counting stock, so the quantity in the file was left out. Turn on stock counting for it first.');
      }

      // A column this kind of product does not have is left out, with why.
      Object.keys(entry.changes).forEach(field => {
        const refusal = typeRefusal(product.type, field);
        if (!refusal) return;
        delete entry.changes[field];
        notes.push(refusal + ' That part of the row was left out.');
      });

      entry.note = Array.from(new Set(notes)).join(' ');

      if (Object.keys(entry.changes).length === 0 && entry.note) {
        problems += 1;
      }

      // Mirrors ProductExport::stock_is_as_previewed: on apply, a row whose
      // stock is not what its preview showed is left alone.
      const shown = row.previewed && typeof row.previewed === 'object' ? row.previewed : null;
      if (apply && shown && entry.changes.stockQuantity
        && (!('stockQuantity' in shown) || String(shown.stockQuantity).trim() !== entry.changes.stockQuantity.from)) {
        entry.changes = {};
        entry.problem = 'The stock for this product changed after the preview, so nothing in this row was changed. Import the file again to see the current numbers.';
        problems += 1;
        out.push(entry);
        return;
      }

      if (Object.keys(entry.changes).length > 0) {
        willChange += 1;

        if (apply) {
          Object.keys(entry.changes).forEach(field => {
            product[field] = entry.changes[field].to;
          });
          product.version = String(Number(String(product.version).split(':')[0]) + 1) + ':' + String(product.version).split(':')[1];
        }
      }

      out.push(entry);
    });

    return { status: 200, payload: { data: {
      applied: apply, rows: out, willChange, problems, columns: IMPORTABLE,
    } } };
  }

  if (path === 'products/batch' && method === 'POST') {
    const action = String(body.action || '');
    const items = Array.isArray(body.items) ? body.items : [];

    if (!['status', 'trash'].includes(action)) {
      return { status: 400, payload: { code: 'kzsm_unknown_bulk_action',
        message: 'That is not something the portal can do to several products at once.', data: { status: 400 } } };
    }

    if (items.length === 0) {
      return { status: 400, payload: { code: 'kzsm_nothing_selected', message: 'No products were selected.', data: { status: 400 } } };
    }

    const done = [];
    const failed = [];

    items.forEach(item => {
      const id = Number(item.id);
      const product = products.find(p => p.id === id);

      if (!product) {
        failed.push({ id, code: 'kzsm_product_not_found', message: 'We could not find that product.' });
        return;
      }

      const allowed = action === 'trash' ? product.capabilities.canDelete : product.capabilities.canEdit;

      if (!allowed) {
        failed.push({ id, code: 'kzsm_cannot_change',
          message: action === 'trash'
            ? 'You do not have permission to remove this product.'
            : 'You do not have permission to change this product.' });
        return;
      }

      if (item.version && item.version !== product.version) {
        failed.push({ id, code: 'kzsm_product_conflict',
          message: 'This product was changed somewhere else while you were editing it.' });
        return;
      }

      if (action === 'trash') {
        products.splice(products.indexOf(product), 1);
      } else {
        product.status = String(body.status);
        product.statusLabel = { publish: 'Published', draft: 'Draft', pending: 'Pending Review' }[body.status] || body.status;
        product.version = String(Number(String(product.version).split(':')[0]) + 1) + ':' + String(product.version).split(':')[1];
      }

      done.push(id);
    });

    return { status: 200, payload: { data: { action, done, failed } } };
  }

  if (path === 'inventory/batch' && method === 'POST') {
    // Mirrors the server: each item is resolved and version-checked on its own,
    // one failure does not stop the rest, and the answer says which did what.
    const items = Array.isArray(body.items) ? body.items : [];

    if (items.length === 0) {
      return { status: 400, payload: { code: 'kzsm_nothing_to_save', message: 'There were no changes to save.', data: { status: 400 } } };
    }

    // Mirrors InventoryController::update_many: more than MAX_PER_PAGE items
    // are refused outright, before anything is written.
    if (items.length > 100) {
      return { status: 400, payload: { code: 'kzsm_too_many_items',
        message: 'Only 100 items can be saved at once. Please save these in smaller batches.', data: { status: 400 } } };
    }

    const saved = [];
    const failed = [];
    const touched = new Set();
    const queue = [];

    items.forEach(item => {
      const id = Number(item.id);
      const product = products.find(p => p.id === id);
      const owner = product || products.find(p => (variations[p.id] || []).some(v => v.id === id));

      if (!owner) {
        failed.push({ id, code: 'kzsm_product_not_found', message: 'We could not find that item.' });
        return;
      }

      queue.push({ id, item, owner, target: product || (variations[owner.id] || []).find(v => v.id === id) });
    });

    // Mirrors InventoryController: products before variations, because saving
    // a variation saves its product too and moves the product's version on.
    const ordered = queue.filter(entry => entry.target === entry.owner).concat(queue.filter(entry => entry.target !== entry.owner));

    ordered.forEach(({ id, item, owner, target }) => {
      if (item.version && item.version !== target.version) {
        failed.push({ id, code: 'kzsm_stock_conflict',
          message: 'The stock for this item changed while this screen was open. Reload to see the current numbers.' });
        return;
      }

      if ('stockQuantity' in item && item.stockQuantity !== '' && !isStockQuantity(item.stockQuantity)) {
        failed.push({ id, code: 'kzsm_invalid_stock', message: STOCK_QUANTITY_MESSAGE });
        return;
      }

      // A refused field's reason is what the line shows, as on the server.
      const refusals = inventoryRefusals(target, owner, item);

      if (Object.keys(refusals).length) {
        failed.push({ id, code: 'kzsm_invalid_stock', message: Object.values(refusals)[0] });
        return;
      }

      if ('stockQuantity' in item) target.stockQuantity = String(item.stockQuantity);
      if ('stockStatus' in item && !target.manageStock) target.stockStatus = String(item.stockStatus);
      touchVersion(target);
      if (target !== owner) touchVersion(owner);

      saved.push(id);
      touched.add(owner.id);
    });

    return { status: 200, payload: { data: {
      saved,
      failed,
      rows: Array.from(touched).map(ownerId => toStockRow(products.find(p => p.id === ownerId))),
    } } };
  }

  const stockRoute = path.match(/^inventory\/(\d+)$/);

  if (stockRoute && (method === 'PATCH' || method === 'PUT')) {
    const id = Number(stockRoute[1]);
    const product = products.find(p => p.id === id);
    const owner = product || products.find(p => (variations[p.id] || []).some(v => v.id === id));

    if (!owner) {
      return { status: 404, payload: { code: 'kzsm_product_not_found', message: 'We could not find that item.', data: { status: 404 } } };
    }

    const target = product || (variations[owner.id] || []).find(v => v.id === id);

    if (body.version && body.version !== target.version) {
      return { status: 409, payload: { code: 'kzsm_stock_conflict',
        message: 'The stock for this item changed while this screen was open. Reload to see the current numbers.',
        data: { status: 409 } } };
    }

    const refusals = inventoryRefusals(target, owner, body);

    if ('stockQuantity' in body && body.stockQuantity !== '' && !isStockQuantity(body.stockQuantity) && !refusals.stockQuantity) {
      refusals.stockQuantity = STOCK_QUANTITY_MESSAGE;
    }

    if (Object.keys(refusals).length) {
      return { status: 422, payload: { code: 'kzsm_invalid_stock', message: 'Please check the highlighted fields and try again.',
        data: { status: 422, fields: refusals } } };
    }

    if ('stockQuantity' in body) target.stockQuantity = String(body.stockQuantity);
    if ('stockStatus' in body && !target.manageStock) target.stockStatus = String(body.stockStatus);
    touchVersion(target);
    if (target !== owner) touchVersion(owner);

    return { status: 200, payload: { data: toStockRow(owner) } };
  }

  if (path === 'media' && method === 'GET') {
    const search = String(query.get('search') || '').toLowerCase();
    const matching = search
      ? photos.filter(p => p.title.toLowerCase().includes(search) || p.filename.includes(search))
      : photos;
    const perPage = Number(query.get('per_page') || 24);
    const page = Number(query.get('page') || 1);

    return { status: 200, payload: {
      data: matching.slice((page - 1) * perPage, page * perPage),
      meta: { pagination: { page, perPage, total: matching.length } },
    } };
  }

  if (path === 'media' && method === 'POST') {
    const created = {
      ...buildPhotos()[0],
      id: nextPhotoId++,
      title: 'Uploaded photo',
      filename: `uploaded-${nextPhotoId}.jpg`,
      alt: '',
      canEdit: true,
    };
    photos.unshift(created);
    return { status: 201, payload: { data: created } };
  }

  const photo = path.match(/^media\/(\d+)$/);

  if (photo && (method === 'PATCH' || method === 'PUT')) {
    const index = photos.findIndex(p => p.id === Number(photo[1]));
    if (index === -1) return { status: 404, payload: { code: 'kzsm_invalid_image', message: 'That image is no longer in your library.', data: { status: 404 } } };
    // Mirrors the media.edit check on the route.
    if (!photos[index].canEdit) return { status: 403, payload: { code: 'kzsm_forbidden', message: 'You do not have permission to do that.', data: { status: 403 } } };
    photos[index] = { ...photos[index], alt: String(body.alt || '') };
    return { status: 200, payload: { data: photos[index] } };
  }

  return null;
}

function reset() {
  fieldsMock.reset();
  products = buildProducts();
  orders = buildOrders();
  coupons = buildCoupons();
  nextCouponId = 7100;
  photos = buildPhotos();
  attributes = buildAttributes();
  variations = buildVariations();
  createdLog = [];
  nextId = 500;
  nextPhotoId = 950;
  nextVariationId = 9100;
}

// The dashboard shows the same headline block as the top of the reports screen,
// so the harness builds it from the same fixtures rather than writing a second
// set of numbers that could disagree with them.
function headline(rangeId) {
  const range = reportRange(new URLSearchParams({ range: rangeId }));
  const comparison = previousRange(range);
  const totals = reportTotals(range);
  const previous = reportTotals(comparison);

  return {
    range: rangePayload(range),
    comparison: rangePayload(comparison),
    interval: range.interval,
    dateBasis: 'paid',
    totals,
    previous,
    change: reportChange(totals, previous),
    points: reportPoints(range),
  };
}

module.exports = { handle, reset, headline };
