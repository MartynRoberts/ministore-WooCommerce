import { cache } from "react";
import { seoFields } from "@/lib/woo";
import { getStore } from "@/lib/seo/store";
import { metadata, home } from "@/lib/seo/model";
import { cookies } from "next/headers";
import { notFound } from "next/navigation";
import { api } from "@/lib/api";
import { parseContent } from "@/lib/content";
import { wooInternal } from "@/lib/woo-url";
import StoreHome from "../_components/StoreHome";

const preview = cache(async () => {
  const jar = await cookies();
  const ticket = jar.get("mini_preview")?.value;
  const session = jar.getAll().find(({ name }) =>
    /^wordpress_logged_in_[a-f0-9]{32}$/.test(name),
  );
  if (!ticket || !session) notFound();

  const response = await fetch(wooInternal + "/wp-json/ministore/v1/home-preview", {
    method: "POST",
    cache: "no-store",
    redirect: "error",
    signal: AbortSignal.timeout(10000),
    headers: {
      "X-Mini-Preview": ticket,
      Cookie: session.name + "=" + encodeURIComponent(session.value),
    },
  });
  if (!response.ok) notFound();
  return response.json();
});

export async function generateMetadata() {
  const [store, data] = await Promise.all([getStore(), preview()]);
  const fields = seoFields.safeParse(data.seo);
  const result = metadata(store, { ...home(store), fields: fields.success ? fields.data : store.home });
  return { ...result, robots: { index: false, follow: false } };
}

export default async function HomePreview() {
  const content = parseContent(await preview());
  return <StoreHome content={content} products={await api.getProducts()} />;
}
