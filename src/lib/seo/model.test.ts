jest.mock("@/lib/woo-url", () => ({ wooPublic: "https://shop.example.org" }));

import { detail, home, metadata, parseStore, sitemapEntries, titleFor, type Product } from "./model";
import { graph, policies } from "./graph";
import { wooProduct } from "../woo";

const base = "https://shop.example.org";
const visible = { hidden: false };
const raw = {
  version: 1, production: true, global: visible, home: visible, shop: visible, help: visible,
  categories: { tops: { ...visible, name: "Tops", intro: "" } }, organisation: {},
};
const store = parseStore(raw, base, true);
const product: Product = wooProduct({
  id: 18, name: "T-shirt", sku: "TOP", type: "simple", description: "Cotton", categories: [{ slug: "tops" }],
  tags: [], brands: [], images: [{ src: base + "/wp-content/uploads/top.jpg" }], is_purchasable: true, is_in_stock: false,
  average_rating: "0", review_count: 0,
  prices: { currency_code: "GBP", currency_minor_unit: 2, price: "500", regular_price: "700" },
  extensions: { ministore: { seo: visible, stock: 0, sizes: [], source: 7 } },
});

test("templates, duplicates, fallback and explicit social overrides", () => {
  expect(titleFor(store, home(store))).toBe("Mini Store | Ecommerce Portfolio Demo");
  expect(titleFor(store, detail(product))).toBe("T-shirt – £5.00 | Mini Store");
  const custom = parseStore({ ...raw, global: { ...visible, site: "Store", separator: "-",
    productTemplate: "%product_name% %separator% %site_name% %separator% %site_name%" } }, base, true);
  const page = detail(product);
  expect(titleFor(custom, page)).toBe("T-shirt - Store");
  const override = { ...page, fields: { ...visible, title: "Manual", socialTitle: "Share", description: "Custom" } };
  expect(metadata(custom, override)).toMatchObject({
    title: { absolute: "Manual" }, description: "Custom", robots: { index: true },
    openGraph: { title: "Share", description: "Custom", url: base + "/products/7" }, twitter: { title: "Share" },
  });
  expect(metadata(custom, page).description).toBe("Cotton");
});

test("visibility requires production, explicit approval, public host, valid response and unhidden route", () => {
  for (const disabled of [parseStore(raw, base, false), parseStore(raw, "https://ministore.local", true),
    parseStore({ ...raw, production: false }, base, true), parseStore(null, base, true),
    parseStore({ ...raw, global: { hidden: true } }, base, true)]) {
    expect(sitemapEntries(disabled, [product])).toEqual([]);
    expect(metadata(disabled, home(disabled)).robots).toMatchObject({ index: false });
  }
  expect(sitemapEntries(store, [product]).map(row => row.url)).toEqual(
    ["/", "/help", "/products", "/products?category=tops", "/products/7"].map(path => base + path));
  expect(sitemapEntries(store, [product]).at(-1)?.images).toEqual([base + "/woo-media/top.jpg"]);
  const hidden = { ...product, seo: { hidden: true } };
  expect(metadata(store, detail(hidden)).robots).toMatchObject({ index: false });
  expect(sitemapEntries({ ...store, categories: {}, help: { hidden: true } }, [hidden])).toHaveLength(2);
});

test("sale, stock, references and variants come from public Woo values only", () => {
  const nodes = graph(store, detail(product))["@graph"];
  expect(nodes.map(n => n["@type"])).toEqual(["OnlineStore", "WebSite", "WebPage", "BreadcrumbList", "Product"]);
  expect(nodes.at(-1)).toMatchObject({ offers: { price: "5.00", priceCurrency: "GBP",
    availability: "https://schema.org/OutOfStock", seller: { "@id": nodes[0]["@id"] } } });
  expect(JSON.stringify(nodes)).not.toMatch(/aggregateRating|LocalBusiness|shippingDetails|merchantReturnDays/);
  const variable = { ...product, sizes: [{ id: 70, label: "S" as const, price: 6, stock: 2 }] };
  expect(graph(store, detail(variable))["@graph"].at(-1)).toMatchObject({
    "@type": "ProductGroup", hasVariant: [{ size: "S", offers: { url: base + "/products/7?size=S", price: "6.00" } }],
  });
});

test("verified policy fields and media allowlist", () => {
  const policy = parseStore({ ...raw, global: { ...visible, country: "GB", rate: "3.50", handling: "1", transit: "2", days: "14",
    image: { url: "http://wordpress/private.jpg", width: 4, height: 2, alt: "" } } }, base, true);
  expect(policy.global.image).toBeNull();
  expect(policies(policy)).toMatchObject({ shipping: { shippingRate: { value: 3.5 } }, returns: { merchantReturnDays: 14 } });
});

test("only matching published counts yield ratings and verified locations are connected", () => {
  const location = {
    "@type": "Store", name: "Test", openingHours: ["Mo 09:00-17:00"],
    address: { "@type": "PostalAddress", streetAddress: "Test", addressLocality: "Test", postalCode: "Test", addressCountry: "GB" },
  };
  const configured = parseStore({ ...raw, organisation: { locations: { ["a".repeat(64)]: location },
    profiles: ["https://wordpress.local", "https://social.example.org/store"] } }, base, true);
  const rated = { ...product, rating: 4, reviewCount: 1,
    reviews: [{ reviewerName: "Test", date: "2026-01-01", rating: 4, comment: "Test" }] };
  const nodes = graph(configured, detail(rated))["@graph"];
  expect(nodes[0]).toMatchObject({ sameAs: ["https://social.example.org/store"], department: [{ "@id": nodes[1]["@id"] }] });
  expect(nodes[1]).toMatchObject(location);
  expect(nodes.at(-1)).toMatchObject({ aggregateRating: { ratingValue: 4, reviewCount: 1 }, review: [{ reviewRating: { ratingValue: 4 } }] });
  const stale = graph(store, detail({ ...rated, reviewCount: 2 }));
  expect(JSON.stringify(stale)).not.toContain("aggregateRating");
});

test("missing imagery, unsafe URLs and missing overrides use public defaults", () => {
  const page = detail({ ...product, images: [], description: "", seo: null });
  expect(metadata(store, page)).toMatchObject({
    robots: { index: false }, openGraph: { images: [{ url: base + "/home-hero.jpg" }] },
  });
  expect(JSON.stringify(graph(store, page))).not.toContain("product-placeholder");
  expect(titleFor(store, { ...home(store), kind: "page", name: "Help | Mini Store" })).toBe("Help | Mini Store");
});
