import { getContent } from "@/lib/content";
import { api } from "@/lib/api";
import type { Metadata } from "next";
import StoreHome from "./_components/StoreHome";

export const metadata: Metadata = {
  title: { absolute: "Mini Store | Ecommerce Portfolio Demo" },
  alternates: { canonical: "/" },
};

export default async function HomePage() {
  const [products, content] = await Promise.all([
    api.getProducts(),
    getContent(),
  ]);
  return <StoreHome content={content} products={products} />;
}
