// Mock products data and endpoint handlers for the browser harness.
// Throwaway test infrastructure; not part of the plugin.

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

const BLANK = {
  id: 0, type: 'simple', typeLabel: 'Simple product', name: '', status: 'draft',
  shortDescription: '', description: '', regularPrice: '', salePrice: '', saleFrom: '', saleTo: '',
  sku: '', manageStock: false, stockQuantity: '', stockStatus: 'instock', backorders: 'no',
  lowStockAmount: '', soldIndividually: false, categories: [], tags: [],
  imageId: 0, galleryIds: [], gallery: [],
  statusLabel: 'Draft', isOnSale: false, image: null, permalink: '', version: '', updatedAt: '',
  supports: { pricing: true, inventory: true, stockStatus: true },
  capabilities: { canEdit: true, canDelete: false }, notice: '',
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
    };
  });
}

// Custom fields, as an administrator would have approved them: an allow-list
// with a label and a type each, never an enumeration of whatever meta a
// product happens to carry.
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
      description: `<p>The full description of the ${name.toLowerCase()}.</p>`,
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
      permalink: `http://localhost:8765/product/${id}/`,
      version: String(1700000000 + index) + ':' + (managed ? String(quantity) : 'n'),
      priceOutOfDate: index === 1,
      updatedAt: `2026-09-${String(1 + (index % 22)).padStart(2, '0')}T10:00:00+00:00`,
      supports: { pricing: type !== 'variable' && type !== 'grouped', inventory: type !== 'grouped', stockStatus: type !== 'variable' && type !== 'grouped' },
      capabilities: { canEdit: true, canDelete: index !== 0 },
      notice: type === 'variable' ? 'hasOptions' : type === 'simple' ? '' : 'otherType',
    };
  });
}

let products = buildProducts();
let photos = buildPhotos();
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

function withPhotos(p) {
  return {
    ...p,
    customFields: CUSTOM_FIELDS,
    customFieldSections: CUSTOM_SECTIONS,
    customFieldValues: customValuesFor(p),
    customFieldMedia: {},
    image: photos.find(photo => photo.id === p.imageId) || null,
    gallery: (p.galleryIds || []).map(id => photos.find(photo => photo.id === id)).filter(Boolean),
  };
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
    canEdit: p.capabilities.canEdit, canDelete: p.capabilities.canDelete,
  };
}

function handle(method, path, query, body) {
  if (path === 'products/options') {
    return { status: 200, payload: { data: {
      statuses: STATUSES, editableStatuses: STATUSES, types: TYPES,
      categories: CATEGORIES, categoriesTruncated: false,
      stock: [
        { value: 'instock', label: 'In stock' }, { value: 'lowstock', label: 'Low stock' },
        { value: 'outofstock', label: 'Out of stock' }, { value: 'onbackorder', label: 'On backorder' },
      ],
      stockStatuses: STOCK_STATUSES, backorders: BACKORDERS, blank: BLANK,
    } } };
  }

  if (path === 'products' && method === 'GET') {
    let rows = products.slice();
    const search = (query.get('search') || '').toLowerCase();

    if (search) rows = rows.filter(p => p.name.toLowerCase().includes(search) || p.sku.toLowerCase().includes(search));
    if (query.get('status')) rows = rows.filter(p => p.status === query.get('status'));
    if (query.get('type')) rows = rows.filter(p => p.type === query.get('type'));
    if (query.get('category')) rows = rows.filter(p => p.categories.includes(Number(query.get('category'))));

    const stock = query.get('stock');
    if (stock === 'outofstock') rows = rows.filter(p => p.stockStatus === 'outofstock');
    if (stock === 'onbackorder') rows = rows.filter(p => p.stockStatus === 'onbackorder');
    if (stock === 'instock') rows = rows.filter(p => p.stockStatus === 'instock');
    if (stock === 'lowstock') rows = rows.filter(p => toRow(p).stock.isLow);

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

      const errors = {};
      if ('name' in body && !String(body.name).trim()) errors.name = 'Please give this product a name.';
      if ('regularPrice' in body && body.regularPrice !== '' && Number.isNaN(Number(body.regularPrice))) errors.regularPrice = 'Please enter a number.';
      if ('salePrice' in body && body.salePrice !== '' && Number(body.salePrice) >= Number(body.regularPrice ?? products[index].regularPrice)) {
        errors.salePrice = 'The sale price must be lower than the regular price.';
      }
      if (Object.keys(errors).length) {
        return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors } } };
      }

      if (body.customFields) {
        const bad = {};
        Object.keys(body.customFields).forEach(key => {
          const definition = CUSTOM_FIELDS.find(f => f.key === key);
          if (!definition || definition.editable === false) return;
          if (definition.type === 'number' && body.customFields[key] !== '' && Number(body.customFields[key]) < 1) {
            bad[key] = 'Please enter 1 or more.';
          }
        });
        if (Object.keys(bad).length) {
          return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: bad } } };
        }
      }

      const updated = { ...products[index] };
      Object.keys(body).forEach(key => { if (key !== 'version' && key !== 'customFields') updated[key] = body[key]; });

      if (body.customFields) {
        const stored = { ...customValuesFor(products[index]) };
        Object.keys(body.customFields).forEach(key => {
          const definition = CUSTOM_FIELDS.find(f => f.key === key);
          // A read-only field is never written, whatever the browser sent.
          if (!definition || definition.editable === false) return;
          stored[key] = body.customFields[key];
        });
        updated.customFieldValues = stored;
      }
      updated.statusLabel = (STATUSES.find(s => s.value === updated.status) || {}).label;
      updated.version = String(Number(updated.version) + 1);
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
    const copy = { ...source, id: nextId++, name: `${source.name} (Copy)`, status: 'draft', statusLabel: 'Draft', sku: `${source.sku}-1` };
    products.unshift(copy);
    return { status: 200, payload: { data: copy } };
  }

  if (path === 'products' && method === 'POST') {
    const errors = {};
    if (!String(body.name || '').trim()) errors.name = 'Please give this product a name.';
    if (Object.keys(errors).length) {
      return { status: 422, payload: { code: 'kzsm_invalid_product', message: 'Please check the highlighted fields and try again.', data: { status: 422, fields: errors } } };
    }
    const created = { ...BLANK, ...body, id: nextId++, typeLabel: 'Simple product', version: '1700000999', updatedAt: '2026-09-22T12:00:00+00:00', permalink: 'http://localhost:8765/product/new/' };
    created.statusLabel = (STATUSES.find(s => s.value === created.status) || {}).label;
    products.unshift(created);
    return { status: 200, payload: { data: withPhotos(created) } };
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
    };
    photos.unshift(created);
    return { status: 201, payload: { data: created } };
  }

  const photo = path.match(/^media\/(\d+)$/);

  if (photo && (method === 'PATCH' || method === 'PUT')) {
    const index = photos.findIndex(p => p.id === Number(photo[1]));
    if (index === -1) return { status: 404, payload: { code: 'kzsm_invalid_image', message: 'That image is no longer in your library.', data: { status: 404 } } };
    photos[index] = { ...photos[index], alt: String(body.alt || '') };
    return { status: 200, payload: { data: photos[index] } };
  }

  return null;
}

function reset() { products = buildProducts(); photos = buildPhotos(); nextId = 500; nextPhotoId = 950; }

module.exports = { handle, reset };
