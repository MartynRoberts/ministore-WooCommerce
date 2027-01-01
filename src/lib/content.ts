import { wooInternal } from "@/lib/woo-url";
import "server-only";
import { z } from "zod";
import defaults from "@/data/home.json";
import type { Product } from "@/types";

const plain = z.string().trim().min(1);
const text = plain.max(80);
const image = z
  .string()
  .regex(/^\/woo-media\/(?:[\w-]+\/)*[\w-][\w.-]*\.(?:jpe?g|webp|png)$/i);
const slug = z.string().regex(/^[a-z0-9-]+$/);
const faq = z.object({ question: plain.max(250), answer: plain.max(3000) });
const schema = z.object({
  business: z
    .object({
      name: plain.max(120).catch("Mini Store"),
      summary: plain.max(350).catch(""),
      email: z.string().email().catch(""),
      phone: z
        .string()
        .regex(/^[+\d ()-]{3,45}$/)
        .catch(""),
    })
    .catch({ name: "Mini Store", summary: "", email: "", phone: "" }),
  faqs: z
    .array(faq.nullable().catch(null))
    .catch([])
    .transform((rows) => rows.filter((row) => row !== null)),
  home: z
    .object({
      tagline: text.catch(defaults.tagline),
      button: text.catch(defaults.button),
      hero: image.catch(defaults.hero),
      destination: slug.catch(""),
      popular: text.catch(defaults.popular),
      categoryButton: text.catch(defaults.categoryButton),
      promotions: text.catch(defaults.promotions),
      shop: text.catch(defaults.shop),
      featured: text.catch(defaults.featured),
      view: text.catch(defaults.view),
      viewDestination: slug.catch(""),
      categories: z.array(slug.catch("")).max(8).catch([]),
      products: z.array(z.number().int().positive().catch(0)).max(10).catch([]),
      tiles: z
        .array(
          z
            .object({
              title: text.catch(""),
              image: image.catch(""),
              category: slug.catch(""),
            })
            .catch({ title: "", image: "", category: "" }),
        )
        .max(4)
        .catch([]),
    })
    .catch(defaults),
});

export function parseContent(input: unknown) {
  const result = schema.safeParse(input);
  return result.success ? result.data : schema.parse({});
}

export async function getContent() {
  try {
    const response = await fetch(
      wooInternal + "/wp-json/ministore/v1/content",
      {
        cache: "no-store",
        redirect: "error",
        signal: AbortSignal.timeout(10000),
      },
    );
    if (response.ok) return parseContent(await response.json());
  } catch {
    // Content is optional. Catalogue availability is handled separately.
  }
  return parseContent({});
}

export function homepage(home: typeof defaults, products: Product[]) {
  const categories = new Set(products.map((p) => p.category));
  const selected = [...new Set(home.categories)].filter((slug) =>
    categories.has(slug),
  );
  const fallback = [
    ...new Set([...defaults.categories, ...Array.from(categories).sort()]),
  ]
    .filter((slug) => categories.has(slug))
    .slice(0, 8);
  const featured = [...new Set(home.products)].flatMap((id) =>
    products.filter((p) => p.id === id),
  );
  const link = (slug: string) =>
    categories.has(slug)
      ? "/products?category=" + encodeURIComponent(slug)
      : "/products";
  return {
    ...home,
    destination: link(home.destination),
    viewDestination: link(home.viewDestination),
    categories: selected.length ? selected : fallback,
    products: featured.length ? featured : products.slice(0, 10),
    tiles: defaults.tiles.map((original, index) => {
      const tile = home.tiles[index];
      const category = categories.has(tile?.category)
        ? tile.category
        : original.category;
      return {
        title: tile?.title || original.title,
        image: tile?.image || original.image,
        category,
        href: link(category),
        size: index === 1 || index === 2 ? "tall" : "short",
      };
    }),
  };
}
