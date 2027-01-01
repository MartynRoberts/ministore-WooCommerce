import { wooInternal } from "@/lib/woo-url";
import "server-only";
import { cache } from "react";
import { wooProduct, wooReviews } from "./woo";

const base = wooInternal + "/wp-json/wc/store/v1/products";
async function request(path: string) {
  const response = await fetch(base + path, {
    cache: "no-store", redirect: "error", signal: AbortSignal.timeout(15000),
  });
  if (!response.ok) throw new Error("Catalogue unavailable");
  const rows: unknown = await response.json();
  const total = response.headers.get("X-WP-Total");
  if (!Array.isArray(rows) || !total || !/^\d+$/.test(total) || !Number.isSafeInteger(Number(total))) {
    throw new Error("Invalid WooCommerce response");
  }
  return { rows, total: Number(total) };
}

async function collection(path: string) {
  const rows: unknown[] = [];
  let expected: number | undefined;
  for (let page = 1; ; page++) {
    const result = await request(path + "&per_page=100&page=" + page);
    expected ??= result.total;
    if (expected !== result.total || result.rows.length !== Math.min(100, expected - rows.length)) {
      throw new Error("Catalogue changed during pagination");
    }
    rows.push(...result.rows);
    if (rows.length === expected) return rows;
  }
}

export async function freshProducts() {
  const rows = await collection("?catalog_visibility=visible&orderby=id&order=asc");
  const products = rows.map(wooProduct);
  const ids = products.flatMap(p => [p.wooId, ...p.sizes.map(size => size.id)]);
  if (new Set(ids).size !== ids.length || new Set(products.map(p => p.id)).size !== products.length) {
    throw new Error("Duplicate WooCommerce identity");
  }
  return products.sort((a, b) => a.id - b.id);
}

// Only anonymous product data can be reused. A failed reachability check
// must never return the previous prices. Checkout always calls freshProducts.
let catalogue: { revision: string; expires: number; products: ReturnType<typeof freshProducts> } | undefined;
const getProducts = cache(async () => {
  const response = await fetch(wooInternal + "/wp-content/uploads/ministore-revision.txt", {
    cache: "no-store", redirect: "error", signal: AbortSignal.timeout(15000),
  });
  if (response.status === 404) return freshProducts(); // WordPress initialises the marker on its first request.
  if (!response.ok) throw new Error("Catalogue unavailable");
  const revision = await response.text();
  if (!/^[a-f0-9-]{36}$/.test(revision)) throw new Error("Invalid catalogue revision");
  if (!catalogue || catalogue.revision !== revision || catalogue.expires < Date.now()) {
    const products = freshProducts();
    catalogue = { revision, expires: Date.now() + 60000, products };
    products.catch(() => {
      if (catalogue?.products === products) catalogue = undefined;
    });
  }
  return catalogue.products;
});
export const api = {
  getProducts,
  async getProduct(id: number) {
    if (!Number.isSafeInteger(id) || id <= 0) return null;
    return (await getProducts()).find(product => product.id === id) ?? null;
  },
  async reviews(wooId: number) {
    return wooReviews.parse(await collection("/reviews?product_id=" + wooId));
  },
};
