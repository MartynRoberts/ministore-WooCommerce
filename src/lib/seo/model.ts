import { z } from "zod";
import type { Metadata, MetadataRoute } from "next";
import { seoFields, seoImage, type wooProduct } from "../woo";
import { formatGBP } from "@/utils/money";

const text = z.string().trim().max(600).optional().catch(undefined);
const place = z.object({
  "@type": z.string().regex(/^[A-Z]\w+$/), name: z.string(), telephone: text,
  address: z.object({
    "@type": z.literal("PostalAddress"), streetAddress: z.string(), addressLocality: z.string(),
    addressCountry: z.string(), postalCode: z.string(), addressRegion: text,
  }),
  openingHours: z.array(z.string()).optional(),
  geo: z.object({ "@type": z.literal("GeoCoordinates"), latitude: z.number().min(-90).max(90), longitude: z.number().min(-180).max(180) }).optional(),
});
const category = seoFields.extend({ name: z.string(), intro: z.string(), photo: seoImage });
const days = z.string().regex(/^\d{1,3}$/).optional();
const schema = z.object({
  version: z.literal(1), production: z.boolean(),
  global: seoFields.extend({
    site: text, defaultTitle: text, separator: text, logo: seoImage,
    locale: z.string().regex(/^[a-z]{2,3}_[A-Z]{2}$/).optional().catch(undefined),
    homeTemplate: text, pageTemplate: text, productTemplate: text, categoryTemplate: text, shopTemplate: text,
    country: z.string().regex(/^[A-Z]{2}$/).optional(), days, handling: days, transit: days,
    rate: z.string().regex(/^\d{1,4}(\.\d{1,2})?$/).optional(),
  }),
  home: seoFields, help: seoFields, shop: seoFields,
  categories: z.record(z.string(), category),
  organisation: z.object({
    name: text, legal_name: text, summary: text, phone: text, email: z.email().optional().catch(undefined),
    company_no: text, vat: text, locations: z.record(z.string().regex(/^[a-f0-9]{64}$/), place).catch({}),
    profiles: z.array(z.string()).transform(urls => urls.filter(publicUrl)).catch([]),
  }),
});
export type Store = z.output<typeof schema> & { base: string; live: boolean; enabled: boolean };
export type Product = ReturnType<typeof wooProduct>;
export type Fields = z.output<typeof seoFields>;

export function publicUrl(input: string) {
  try {
    const u = new URL(input);
    return u.protocol === "https:" && !u.username && !u.password &&
      /^[a-z0-9.-]+\.[a-z]{2,}$/i.test(u.hostname) &&
      !/\.(local|localhost|internal|test|invalid|example|lan|home)$/i.test(u.hostname);
  } catch { return false; }
}

export function parseStore(raw: unknown, base: string, authorised: boolean): Store {
  const parsed = schema.safeParse(raw);
  const excluded = { hidden: true };
  const data = parsed.success ? parsed.data : schema.parse({
    version: 1, production: false, global: excluded, home: excluded, help: excluded, shop: excluded,
    categories: {}, organisation: {},
  });
  const live = authorised && data.production && publicUrl(base);
  return { ...data, base, live, enabled: live && !data.global.hidden };
}

export const demo = "Explore Mini Store, a full-stack ecommerce portfolio project with product discovery, favourites, basket, checkout, inventory reservations and order management.";
const sharing = "A full-stack ecommerce portfolio experience with product discovery, checkout and order management.";
type Kind = "home" | "page" | "shop" | "product" | "category";
export type Page = {
  kind: Kind; path: string; name: string; fields: Fields; description?: string;
  photo?: { url: string; alt: string } | null; product?: Product; exclude?: boolean; suffix?: string;
};
export const home = (store: Store): Page => ({
  kind: "home", path: "/", name: store.global.defaultTitle || "Ecommerce Portfolio Demo", fields: store.home,
});
export const help = (store: Store): Page => ({
  kind: "page", path: "/help", name: "Help", fields: store.help,
});
export const categoryPath = (slug: string) => "/products?category=" + encodeURIComponent(slug);
export const photos = (p: Product) => p.images?.filter(path => path.startsWith("/woo-media/")) ?? [];
export function detail(p: Product): Page {
  const image = photos(p)[0];
  return {
    kind: "product", path: "/products/" + p.id, name: p.title, product: p, fields: p.seo ?? { hidden: true },
    description: (p.shortDescription || p.description || [p.brand, p.title, p.category.replaceAll("-", " "), ...p.sizes.map(s => s.label)].filter(Boolean).join(" · ")).slice(0, 160),
    photo: image ? { url: image, alt: p.title } : undefined,
  };
}

export function titleFor({ global: g }: Store, page: Page) {
  const site = g.site || "Mini Store";
  const separator = g.separator || "|";
  const template = g[`${page.kind}Template` as const]
    || (page.kind === "home" ? "%site_name% %separator% %page_title%" : "%page_title% %separator% %site_name%");
  const full = page.product ? page.name + " – " + formatGBP(page.product.price)
    : page.kind === "category" ? page.name + " products" : page.name;
  const tokens: Record<string,string> = {
    page_title: full, product_name: page.name, category_name: page.name, site_name: site, separator,
  };
  const seen = new Set<string>();
  const endsWithSite = [separator, "|", "-", "\u2013", "\u00b7", ":"].some(symbol =>
    full.toLowerCase().endsWith(symbol + " " + site.toLowerCase()));
  const generated = template.replace(/%(\w+)%/g, (_, key: string) => {
    if (key === "site_name" && endsWithSite && template.includes("%page_title%")) return "";
    const value = tokens[key] || "";
    if (key === "separator") return "\u0000";
    if (seen.has(value.toLowerCase())) return "";
    seen.add(value.toLowerCase());
    return value;
  }).split("\u0000").map(part => part.trim()).filter(Boolean)
    .filter((part, i, parts) => parts.indexOf(part) === i)
    .join(" " + separator + " ");
  return (page.fields.title || generated || full || site) + (page.suffix || "");
}

export function metadata(store: Store, page: Page): Metadata {
  const { global: g, base } = store;
  const { fields: f } = page;
  const title = titleFor(store, page);
  const description = f.description || page.description || g.description || demo;
  const canonical = base + page.path;
  const image = f.image || page.photo || g.image || { url: "/home-hero.jpg", width: 1920, height: 1080, alt: "Mini Store ecommerce demo" };
  const social = {
    title: f.socialTitle || f.title || (page.kind === "home" && !g.defaultTitle && !g.homeTemplate ? g.socialTitle : "") || title,
    description: f.socialDescription || f.description || page.description || g.socialDescription || g.description || sharing,
    images: [{ ...image, url: base + image.url }],
  };
  return {
    title: { absolute: title }, description, alternates: { canonical },
    robots: { index: store.enabled && !f.hidden && !page.exclude, follow: true },
    openGraph: { ...social, siteName: g.site || "Mini Store", locale: g.locale || "en_GB", type: "website", url: canonical },
    twitter: { ...social, card: "summary_large_image" },
  };
}

export function sitemapEntries(store: Store, products: Product[]): MetadataRoute.Sitemap {
  if (!store.enabled) return [];
  const { base } = store;
  const rows: MetadataRoute.Sitemap = [];
  for (const [path, fields] of [["/", store.home], ["/help", store.help], ["/products", store.shop]] as const) {
    if (!fields.hidden) rows.push({ url: base + path });
  }
  for (const slug of new Set(products.map(p => p.category))) {
    if (store.categories[slug]?.hidden === false) rows.push({ url: base + categoryPath(slug) });
  }
  for (const p of products) {
    if (p.seo?.hidden !== false) continue;
    rows.push({ url: base + detail(p).path, images: photos(p).map(path => base + path), lastModified: p.seo.modified });
  }
  return rows;
}
