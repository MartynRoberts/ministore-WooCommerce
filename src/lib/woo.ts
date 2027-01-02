import { wooPublic } from "@/lib/woo-url";
import { decodeHTML } from "entities";
import { z } from "zod";
import { normaliseProduct } from "./products";

const id = z.int().positive();
const units = z.int().nonnegative();
const amount = z.string().regex(/^\d+$/).transform(Number).pipe(units);
const text = z.string().transform(value =>
  decodeHTML(value.replace(/<[^>]*>/g, " ")).replace(/\s+/g, " ").trim()
);
const term = z.object({ name: text });
export const seoImage = z.object({
  url: z.string().regex(/^\/woo-media\/(?:[\w-]+\/)*[\w-][\w.-]*\.(?:jpe?g|png|webp)$/i),
  width: id, height: id, alt: text,
}).nullish().catch(null);
const optional = text.optional().catch(undefined);
export const seoFields = z.object({
  title: optional, description: optional, socialTitle: optional, socialDescription: optional,
  image: seoImage, hidden: z.boolean(),
});
const productSeo = seoFields.extend({ modified: z.iso.datetime({offset:true}).optional().catch(undefined), gtin: optional });

const schema = z.object({
  id, name: text, description: text, short_description: optional, sku: z.string(),
  type: z.enum(["simple", "variable"]),
  categories: z.array(z.object({ slug: z.string().min(1) })).nonempty(),
  tags: z.array(term), brands: z.array(term),
  images: z.array(z.object({ src: z.string() })),
  is_in_stock: z.boolean(), is_purchasable: z.boolean(),
  average_rating: z.string().regex(/^\d+(\.\d+)?$/).transform(Number).pipe(z.number().min(0).max(5)),
  review_count: units,
  prices: z.object({
    currency_code: z.literal("GBP"), currency_minor_unit: z.literal(2),
    price: amount, regular_price: amount,
  }),
  extensions: z.object({ ministore: z.object({
    seo: productSeo.nullish().catch(null), source: id, stock: units,
    sizes: z.array(z.object({ id, sku: optional, gtin: optional, label: z.enum(["S", "M", "L", "XL"]), stock: units, price: amount })),
  }) }),
});

export function wooProduct(input: unknown) {
  const p = schema.parse(input);
  const { source, sizes, stock } = p.extensions.ministore;
  if ((p.type === "variable") !== Boolean(sizes.length) ||
      new Set(sizes.map(size => size.label)).size !== sizes.length ||
      (sizes.length && sizes.reduce((sum, size) => sum + size.stock, 0) !== stock)) {
    throw new Error("Invalid WooCommerce sizes");
  }
  const images = p.images.flatMap(({ src }) => {
    if (!src.startsWith(wooPublic + "/")) return [];
    const match = /^\/wp-content\/uploads\/([\w/-]+\.(?:webp|png|jpe?g|gif|avif))$/i.exec(src.slice(wooPublic.length));
    return match ? ["/woo-media/" + match[1]] : [];
  });
  const { price, regular_price: regular, currency_minor_unit } = p.prices;
  const scale = 10 ** currency_minor_unit;
  const available = p.is_in_stock && p.is_purchasable;
  return {
    ...normaliseProduct({
      id: source, title: p.name, description: p.description, sku: p.sku,
      category: p.categories[0].slug, tags: p.tags.map(tag => tag.name), brand: p.brands[0]?.name,
      thumbnail: images[0] ?? "/product-placeholder.svg", images,
      price: price / scale, discountPercentage: regular > price ? 100 * (regular - price) / regular : undefined,
      rating: p.review_count ? p.average_rating : undefined,
    }),
    seo: p.extensions.ministore.seo, shortDescription: p.short_description, currency: p.prices.currency_code,
    wooId: p.id, regularPrice: regular / scale, reviewCount: p.review_count,
    stock: available ? stock : 0,
    sizes: sizes.map(size => ({ ...size, price: size.price / scale, stock: available ? size.stock : 0 })),
  };
}

export const wooReviews = z.array(z.object({
  rating: z.int().min(1).max(5), reviewer: text, review: text, date_created: z.string(),
})).transform(rows => rows.map(row => ({
  rating: row.rating, reviewerName: row.reviewer, comment: row.review, date: row.date_created,
})));
