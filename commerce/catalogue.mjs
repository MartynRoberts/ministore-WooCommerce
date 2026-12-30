import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const snapshot = JSON.parse(readFileSync("src/data/products.json", "utf8")).products;
assert.equal(snapshot.length, 194);
assert.equal(new Set(snapshot.map(item => item.id)).size, 194);

// Synthetic test inventory only. No supplier availability or discount claims.
const inventory = {
  2: { Standard: 0 },
  3: { Standard: 1 },
  83: { S: 0, M: 1, L: 5, XL: 8 },
};
const clothing = new Set(["mens-shirts", "tops", "womens-dresses"]);
export const rows = snapshot.map(({ id, title, description, category, price, images, thumbnail }) => {
  assert(Number.isSafeInteger(id) && id > 0 && title && description && category);
  const decimal = String(price);
  assert.match(decimal, /^\d+(\.\d{1,2})?$/);
  const [whole, fraction = ""] = decimal.split(".");
  const regular = whole + "." + fraction.padEnd(2, "0");
  const sizes = clothing.has(category) ? ["S", "M", "L", "XL"] : [];
  const stock = inventory[id] ?? Object.fromEntries(
    (sizes.length ? sizes : ["Standard"]).map(label => [label, 10]),
  );
  return { id, images, thumbnail, title, description, category, regular, sizes, stock, sale: id === 4 ? "9.99" : "" };
});

export const urls = [...new Set(rows.flatMap(row => [row.thumbnail, ...row.images]))];
