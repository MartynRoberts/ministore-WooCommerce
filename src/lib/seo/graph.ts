import { categoryPath, photos, titleFor, type Store, type Page, type Product } from "./model";

function gtin(code?: string) {
  if (!code || !/^(?:\d{8}|\d{12,14})$/.test(code) || /^0+$/.test(code)) return;
  const sum = [...code].reverse().reduce((sum, digit, i) => sum + Number(digit) * (i % 2 ? 3 : 1), 0);
  return sum % 10 === 0 ? code : undefined;
}

export function policies({ global: g, base }: Store) {
  if (!g.country) return {};
  const duration = (value: string) => ({ "@type": "QuantitativeValue", minValue: Number(value), maxValue: Number(value), unitCode: "DAY" });
  return {
    returns: Number(g.days) > 0 ? {
      "@type": "MerchantReturnPolicy", applicableCountry: g.country, merchantReturnLink: base + "/help#policies",
      returnPolicyCategory: "https://schema.org/MerchantReturnFiniteReturnWindow", merchantReturnDays: Number(g.days),
      returnMethod: "https://schema.org/ReturnByMail", returnFees: "https://schema.org/FreeReturn",
    } : undefined,
    shipping: g.rate && g.handling && g.transit ? {
      "@type": "OfferShippingDetails",
      shippingDestination: { "@type": "DefinedRegion", addressCountry: g.country },
      shippingRate: { "@type": "MonetaryAmount", value: Number(g.rate), currency: "GBP" },
      deliveryTime: { "@type": "ShippingDeliveryTime", handlingTime: duration(g.handling), transitTime: duration(g.transit) },
    } : undefined,
  };
}

function merchandise(store: Store, p: Product, url: string, seller: { "@id": string }) {
  const images = photos(p).map(path => store.base + path);
  const reviews = p.reviews?.filter(r => r.comment && r.reviewerName);
  const offer = (price: number, stock: number, link: string) => ({
    "@type": "Offer", priceCurrency: p.currency, price: price.toFixed(2), seller, url: link,
    availability: "https://schema.org/" + (stock > 0 ? "InStock" : "OutOfStock"),
    shippingDetails: policies(store).shipping,
  });
  const shared = {
    description: p.description || p.shortDescription || undefined,
    image: images.length ? images : undefined, brand: p.brand ? { "@type": "Brand", name: p.brand } : undefined,
  };
  const common = {
    ...shared, "@id": url + "#product", name: p.title, url,
    aggregateRating: p.rating && p.reviewCount && p.reviewCount === p.reviews?.length ? {
      "@type": "AggregateRating", ratingValue: p.rating, reviewCount: p.reviewCount,
    } : undefined,
    review: reviews?.length ? reviews.map(r => ({
      "@type": "Review", author: { "@type": "Person", name: r.reviewerName },
      datePublished: r.date || undefined, reviewBody: r.comment,
      reviewRating: { "@type": "Rating", ratingValue: r.rating, bestRating: 5 },
    })) : undefined,
  };
  if (!p.sizes.length) return {
    ...common, "@type": "Product", sku: p.sku, gtin: gtin(p.seo?.gtin), offers: offer(p.price, p.stock, url),
  };
  return {
    ...common, "@type": "ProductGroup", productGroupID: p.sku || String(p.wooId), variesBy: ["https://schema.org/size"],
    hasVariant: p.sizes.map(size => {
      const link = url + "?size=" + encodeURIComponent(size.label);
      return {
        ...shared, "@type": "Product", "@id": url + "#variation-" + size.id, url: link,
        name: p.title + " – " + size.label, size: size.label, sku: size.sku || undefined, gtin: gtin(size.gtin),
        offers: offer(size.price, size.stock, link),
      };
    }),
  };
}

export function graph(store: Store, page: Page) {
  const { base, global: g, organisation: org } = store;
  const root = base + "/";
  const site = { "@id": root + "#website" };
  const owner = { "@id": root + "#organisation" };
  const url = base + page.path;
  const name = g.site || "Mini Store";
  const locations = Object.entries(org.locations).map(([id, place]) => ({
    ...place, "@id": root + "#place-" + id, parentOrganization: owner,
  }));
  const email = org.email?.endsWith(".invalid") ? undefined : org.email;
  const contact = org.phone || email ? {
    "@type": "ContactPoint", contactType: "customer service", email, telephone: org.phone || undefined,
  } : undefined;
  const product = page.product && merchandise(store, page.product, url, owner);
  const trail = [["Home", root]];
  if (page.kind === "category" || product) trail.push(["Products", base + "/products"]);
  if (page.product) {
    const slug = page.product.category;
    trail.push([store.categories[slug]?.name || slug.replaceAll("-", " "), base + categoryPath(slug)]);
  }
  if (page.kind !== "home") trail.push([page.kind === "shop" ? "Products" : page.name, url]);
  const breadcrumbs = trail.length > 1 ? {
    "@type": "BreadcrumbList", "@id": url + "#breadcrumbs",
    itemListElement: trail.map(([name, item], index) => ({ "@type": "ListItem", name, item, position: index + 1 })),
  } : undefined;
  return {
    "@context": "https://schema.org",
    "@graph": [
      { ...owner, "@type": "OnlineStore", name: org.name || name, url: root, legalName: org.legal_name || undefined,
        identifier: org.company_no || undefined, vatID: org.vat || undefined, description: org.summary || undefined,
        logo: g.logo ? base + g.logo.url : undefined, sameAs: org.profiles.length ? org.profiles : undefined,
        telephone: contact?.telephone, email: contact?.email, contactPoint: contact,
        hasMerchantReturnPolicy: policies(store).returns,
        department: locations.length ? locations.map(location => ({ "@id": location["@id"] })) : undefined,
      },
      ...locations,
      { ...site, "@type": "WebSite", name, url: root, publisher: owner },
      { "@id": url + "#page", "@type": ["shop","category"].includes(page.kind) ? "CollectionPage" : "WebPage",
        url, name: titleFor(store, page), isPartOf: site, publisher: owner,
        breadcrumb: breadcrumbs ? { "@id": breadcrumbs["@id"] } : undefined,
        mainEntity: product ? { "@id": product["@id"] } : undefined,
      },
      ...(breadcrumbs ? [breadcrumbs] : []), ...(product ? [product] : []),
    ],
  };
}
