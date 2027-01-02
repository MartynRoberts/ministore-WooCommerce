import type { MetadataRoute } from "next";
import { getStore } from "@/lib/seo/store";

export const dynamic = "force-dynamic";

export default async function robots(): Promise<MetadataRoute.Robots> {
  const { base, enabled, live } = await getStore();
  return live ? {
    rules: { userAgent: "*", allow: "/", disallow: ["/wp-admin/", "/wp-json/", "/api/"] },
    sitemap: enabled ? base + "/sitemap.xml" : undefined,
  } : { rules: { userAgent: "*", disallow: "/" } };
}
