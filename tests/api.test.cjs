/* eslint-disable @typescript-eslint/no-require-imports */
const { test } = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const ts = require('typescript');
const snapshot = JSON.parse(fs.readFileSync('src/data/products.json', 'utf8').replace(/^\uFEFF/, ''));
function load(path, imports = {}, fetch) {
  const exports = {};
  const code = ts.transpileModule(fs.readFileSync(path, 'utf8'), {
    compilerOptions: { module: ts.ModuleKind.CommonJS, target: ts.ScriptTarget.ES2022, esModuleInterop: true },
  }).outputText;
  vm.runInNewContext(code, { exports, require: id => id === '@/lib/woo-url' ? { wooInternal: 'http://127.0.0.1:8898', wooPublic: 'http://localhost:8898' } : imports[id], fetch, AbortSignal, URLSearchParams, console: { error() {} } });
  return exports;
}
const adapter = load('src/lib/products.ts');
const raw = snapshot.products[0];
const woo = load('src/lib/woo.ts', { './products': adapter, entities: require('entities'), zod: require('zod') });
const row = source => ({
  id: source + 300, name: 'Blue &#38; Black', description: '<p>Cotton</p>', sku: 'edited',
  type: 'simple', categories: [{ slug: 'tops' }], tags: [], brands: [], images: [],
  is_in_stock: true, is_purchasable: true, average_rating: '4.5', review_count: 2,
  prices: { currency_code: 'GBP', currency_minor_unit: 2, price: '999', regular_price: '1299' },
  extensions: { ministore: { source, stock: 1, sizes: [] } },
});
function api(fetch) {
  return load('src/lib/api.ts', { './woo': woo, react: { cache: fn => fn } }, fetch).api;
}
const marker = () => new Response('a'.repeat(36));
const page = (items, total = items.length) => Response.json(items, { headers: { 'X-WP-Total': String(total) } });
test('normalises the full snapshot and maps thumbnail to image', () => {
  const products = adapter.normaliseProducts(snapshot);
  assert.equal(products.length, snapshot.total);
  assert.ok(products.length > 30);
  assert.equal(products[0].image, raw.thumbnail);
  assert.equal(products[0].images[0], raw.images[0]);
  assert.equal(products[0].images.includes(raw.thumbnail), false);
  assert.equal(products[0].description, raw.description);
  assert.equal(new Set(products.map(p => p.id)).size, products.length);
});
test('uses gallery fallback and defaults optional description', () => {
  const product = adapter.normaliseProduct({ ...raw, thumbnail: null, images: ['gallery.jpg'], description: null });
  assert.equal(product.image, 'gallery.jpg');
  assert.equal(product.description, '');
});
test('normalises rich product detail fields without leaking reviewer email', () => {
  const product = adapter.normaliseProduct({ ...raw, discountPercentage: 10, rating: 4.5, stock: 5, tags: ['beauty'], brand: 'Essence', sku: 'SKU1', weight: 2,
    dimensions: { width: 1, height: 2, depth: 3 }, warrantyInformation: '1 month warranty', shippingInformation: 'Ships tomorrow', availabilityStatus: 'Low Stock',
    reviews: [{ rating: 5, comment: 'Great', date: '2024-01-01', reviewerName: 'Alex', reviewerEmail: 'private@example.com' }], returnPolicy: '30 days', minimumOrderQuantity: 2,
    meta: { barcode: '123', updatedAt: '2024-01-01', qrCode: 'qr.png' } });
  assert.equal(product.rating, 4.5);
  assert.equal(product.dimensions.depth, 3);
  assert.equal(product.reviews[0].reviewerEmail, undefined);
  assert.deepEqual(Array.from(product.tags), ['beauty']);
  assert.equal(product.meta.barcode, '123');
});
test('rejects malformed products and envelopes', () => {
  for (const value of [null, {}, { ...raw, price: '10' }, { ...raw, id: -1 }, { ...raw, thumbnail: null, images: [] }]) {
    assert.throws(() => adapter.normaliseProduct(value));
  }
  assert.throws(() => adapter.normaliseProducts([]));
});
test('Woo pagination, stable identities and edits use the public feed', async () => {
  const rows = Array.from({ length: 101 }, (_, i) => row(i + 1));
  let revision = marker;
  const client = api(async (url, options) => {
    assert.equal(options.cache, 'no-store');
    if (url.endsWith('.txt')) return revision();
    assert.match(url, /catalog_visibility=visible/);
    return page(url.endsWith('page=1') ? rows.slice(0, 100) : rows.slice(100), 101);
  });
  assert.equal((await client.getProducts()).length, 101);
  assert.equal((await client.getProduct(101)).wooId, 401);
  rows[100].name = 'New';
  revision = () => new Response('b'.repeat(36));
  assert.equal((await client.getProduct(101)).title, 'New');
  assert.equal(await client.getProduct(999), null);
  assert.equal(await client.getProduct(0), null);
});
test('Woo maps GBP, HTML, rating, local images and size stock', () => {
  const input = row(83);
  input.type = 'variable';
  input.extensions.ministore.sizes = [{ id: 12, label: 'S', stock: 0, price: '999' }, { id: 13, label: 'M', stock: 1, price: '1299' }];
  input.images = [{ src: 'http://localhost:8898/wp-content/uploads/2026/photo.webp' }];
  const p = woo.wooProduct(input);
  assert.equal(p.title, 'Blue & Black');
  assert.equal(p.description, 'Cotton');
  assert.equal(p.rating, 4.5);
  assert.equal(p.image, '/woo-media/2026/photo.webp');
  assert.equal(p.price, 9.99);
  assert.equal(p.regularPrice, 12.99);
  assert.equal(Math.round(p.discountPercentage), 23);
  assert.equal(p.sizes[0].stock, 0);
  assert.equal(p.sizes[1].id, 13);
  assert.equal(p.sizes[1].price, 12.99);
  assert.equal(woo.wooProduct(row(1)).image, '/product-placeholder.svg');
  for (const change of [{ currency_code: 'USD' }, { currency_minor_unit: 0 }, { price: '2.50' }]) {
    assert.throws(() => woo.wooProduct({ ...input, prices: { ...input.prices, ...change } }));
  }
});
test('Woo reviews keep only public display fields', () => {
  const [review] = woo.wooReviews.parse([{
    reviewer: 'Alex', reviewer_email: 'private@example.com', review: '<p>Light &amp; soft</p>',
    date_created: '2026-12-30T11:00:00', rating: 4,
  }]);
  assert.equal(review.comment, 'Light & soft');
  assert.equal(review.rating, 4);
  assert.equal(review.reviewerName, 'Alex');
  assert.equal(review.reviewer_email, undefined);
});

test('failed or inconsistent Woo reads never supply demo products', async () => {
  for (const fail of [
    () => { throw Error('offline'); }, () => new Response(null, {status: 503}),
    () => new Response('invalid'), () => page([{}]), () => page([row(1), row(1)]),
    () => page([row(1)], 101),
  ]) {
    const client = api(async url => url.endsWith('.txt') ? marker() : fail());
    await assert.rejects(client.getProducts());
    await assert.rejects(client.getProduct(1));
  }
  let offline = false;
  const client = api(async url => {
    if (offline) throw Error('offline');
    return url.endsWith('.txt') ? marker() : page([row(1)]);
  });
  assert.equal((await client.getProducts()).length, 1);
  offline = true;
  await assert.rejects(client.getProducts());
});

const catalogue = load('src/features/products/utils/catalogue-query.ts');
const fixture = [
  { id: 1, title: 'Blue shirt', description: 'Cotton', price: 30, category: 'shirts', image: 'a' },
  { id: 2, title: 'Red shirt', description: 'Cotton', price: 20, category: 'shirts', image: 'b' },
  { id: 3, title: 'Blue shoes', description: 'Leather', price: 20, category: 'shoes', image: 'c' },
  { id: 4, title: 'Jacket', description: 'Blue cotton', price: 50, category: 'jackets', image: 'd' },
];
const query = (params) => catalogue.parseCatalogueQuery(new URLSearchParams(params));
const ids = (result) => Array.from(result.items, product => product.id);
test('search and category are combined before pagination, with contextual facets', () => {
  const result = catalogue.queryCatalogue(fixture, query('q=blue&category=shirts&pageSize=1'));
  assert.deepEqual(ids(result), [1]);
  assert.equal(result.total, 1);
  assert.equal(result.facets.categories.length, 3);
  assert.equal(result.facets.categories.find(f => f.value === 'shirts').count, 1);
});
test('sorting is global and deterministic across pages', () => {
  const result = catalogue.queryCatalogue(fixture, query('sort=low-high&pageSize=2&page=2'));
  assert.deepEqual(ids(result), [1, 4]);
  assert.equal(result.total, 4);
  assert.equal(result.totalPages, 2);
  assert.deepEqual(ids(catalogue.queryCatalogue(fixture, query('sort=high-low'))), [4, 1, 2, 3]);
});
test('invalid pagination is normalised, large sizes are bounded, and empty pages are safe', () => {
  const parsed = query('page=1.5&pageSize=999&sort=invalid');
  assert.equal(parsed.page, 1);
  assert.equal(parsed.pageSize, 48);
  assert.equal(parsed.sort, 'relevance');
  const last = catalogue.queryCatalogue(fixture, query('page=999&pageSize=2'));
  assert.equal(last.page, 2);
  assert.deepEqual(ids(last), [3, 4]);
  const empty = catalogue.queryCatalogue(fixture, query('q=missing&page=10'));
  assert.equal(empty.page, 1);
  assert.equal(empty.totalPages, 0);
  assert.equal(empty.items.length, 0);
});
test('favourites constrain totals and facets before pagination', () => {
  const result = catalogue.queryCatalogue(fixture, query('favs=true'), [2, 3]);
  assert.deepEqual(ids(result), [2, 3]);
  assert.equal(result.total, 2);
  assert.equal(result.facets.categories.length, 2);
  assert.equal(catalogue.queryCatalogue(fixture, query('favs=true')).total, 0);
});
test('search supports existing URLs, multiple terms, and title-first relevance', () => {
  assert.deepEqual(ids(catalogue.queryCatalogue(fixture, query('search=blue%20cotton'))), [1, 4]);
  assert.deepEqual(ids(catalogue.queryCatalogue(fixture, query('q=blue'))), [1, 3, 4]);
  assert.equal(query('q=' + 'a'.repeat(300)).search.length, 200);
});
test('catalogue search includes normalised tags and brands', () => {
  const rich = [
    { ...fixture[0], brand: 'Acme', tags: ['summer', 'lightweight'] },
    { ...fixture[1], brand: 'Other', tags: ['winter'] },
  ];
  assert.deepEqual(ids(catalogue.queryCatalogue(rich, query('search=summer'))), [1]);
  assert.deepEqual(ids(catalogue.queryCatalogue(rich, query('search=acme'))), [1]);
});

test('saved searches still match WordPress smart punctuation', () => {
  const watch = { ...fixture[0], title: 'Women’s Wrist Watch' };
  assert.deepEqual(ids(catalogue.queryCatalogue([watch], query("q=women's"))), [1]);
});

const recommendation = load('src/features/products/utils/recommendations.ts');
test('recommendations prioritise shared tags, then category, brand, availability and rating', () => {
  const source = { ...fixture[0], brand: 'Acme', tags: ['summer', 'cotton'], rating: 4, stock: 5 };
  const candidates = [
    { ...fixture[1], category: 'other', tags: ['summer'], rating: 1, stock: 0 },
    { ...fixture[2], category: source.category, brand: source.brand, tags: [], rating: 5, stock: 5 },
    { ...fixture[3], category: source.category, tags: ['cotton'], rating: 3, stock: 5 },
  ];
  assert.deepEqual(Array.from(recommendation.rankRecommendations(source, candidates), product => product.id), [4, 2, 3]);
});

const defaults = require('../src/data/home.json');
const content = load('src/lib/content.ts', { '@/data/home.json': defaults, zod: require('zod') });
test('content rejects bad fields and never supplies commerce records', () => {
  const data = content.parseContent({
    business: { name: 'Shop', email: 'javascript:bad', recipient: 'internal' },
    faqs: [{ question: 'Delivery?', answer: 'By post', notes: 'secret' }, {}],
    home: { hero: '/woo-media/../x.jpg', tagline: ' ', destination: '//evil', products: [2, 2, 999],
      categories: ['removed'], tiles: [{ image: 'https://invalid', category: 'broken' }] },
  });
  const products = [{id: 1, category:'beauty'}, {id: 2, category:'beauty'}];
  const result = content.homepage(data.home, products);
  assert.equal(result.products.length, 1);
  assert.equal(result.products[0], products[1]);
  assert.equal(result.categories[0], 'beauty');
  assert.equal(result.hero, defaults.hero);
  assert.equal(result.tiles[0].image, defaults.tiles[0].image);
  assert.equal(result.tiles[0].href, '/products');
  assert.equal(result.destination, '/products');
  assert.equal(result.tagline, defaults.tagline);
  assert.equal(data.business.email, '');
  assert.equal(data.business.recipient, undefined);
  assert.equal(data.faqs.length, 1);
  assert.equal(data.faqs[0].notes, undefined);
  assert.equal(content.parseContent(null).home.hero, defaults.hero);
});
