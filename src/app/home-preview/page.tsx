import { cookies } from "next/headers";
import { notFound } from "next/navigation";
import { api } from "@/lib/api";
import { parseContent } from "@/lib/content";
import { wooInternal } from "@/lib/woo-url";
import StoreHome from "../_components/StoreHome";

export const metadata = {
  title: "Homepage preview",
  robots: { index: false, follow: false },
};

export default async function HomePreview() {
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
  const content = parseContent(await response.json());
  return <StoreHome content={content} products={await api.getProducts()} />;
}
