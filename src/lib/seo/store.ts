import "server-only";
import { cache } from "react";
import { getSiteUrl } from "../site-url";
import { wooInternal } from "../woo-url";
import { parseStore, publicUrl } from "./model";

export const getStore = cache(async () => {
  const base = getSiteUrl();
  const production = process.env.NODE_ENV === "production" && process.env.VERCEL_ENV !== "preview";
  let raw: unknown;
  try {
    const response = await fetch(wooInternal + "/wp-json/ministore/v1/seo", {
      cache: "no-store", redirect: "error", signal: AbortSignal.timeout(5000),
    });
    if (response.ok) raw = await response.json();
  } catch {
    // Defaults are deliberately non-indexable during an outage.
  }
  const store = parseStore(raw, base, production && process.env.MINISTORE_INDEXING === "enabled");
  if (production && !publicUrl(base) && (store.production || process.env.MINISTORE_INDEXING === "enabled")) {
    throw new Error("Configure the public HTTPS storefront origin");
  }
  return store;
});
