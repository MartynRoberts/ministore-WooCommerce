import type { Metadata } from "next";
import Link from "next/link";
import "./globals.css";
import CatalogueError from "./error";
import { ShopProvider } from "@/features/shop/providers/ShopProvider";
import BasketDrawer from "@/features/basket/components/BasketDrawer";
import { getShopSession } from "@/features/shop/actions/shop";
import HeaderNav from "./_components/HeaderNav";
import SiteFooter from "./_components/SiteFooter";
import HeaderSearch from "@/features/products/components/HeaderSearch";
import { BrandLogo } from "@/components/ui/BrandLogo";
import ProductNav from "@/features/products/components/ProductNav";
import { getStore } from "@/lib/seo/store";
import UmamiAnalytics from "./_components/UmamiAnalytics";
import BackToTopButton from "@/components/BackToTopButton";

export async function generateMetadata(): Promise<Metadata> {
  const { base, global: settings } = await getStore();
  const name = settings.site || "Mini Store";
  return {
    metadataBase: new URL(base),
    title: { default: settings.defaultTitle || name, template: "%s | " + name },
    applicationName: name, appleWebApp: { title: name },
    keywords: ["ecommerce demo", "online store", "Next.js portfolio", "Mini Store"],
    authors: [{ name: "Martyn Roberts" }], creator: "Martyn Roberts",
  };
}

export default async function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  const [session, store] = await Promise.all([getShopSession().catch(() => null), getStore()]);
  if (!session) {
    return <html lang="en"><body><main><CatalogueError /></main></body></html>;
  }

  return (
    <html lang={store.global.locale?.replace("_", "-") || "en"}>
      <body className="bg-canvas text-text">
        <a
          href="#main-content"
          className="fixed left-4 top-4 z-[200] -translate-y-24 rounded-md bg-primary px-4 py-3 font-semibold text-on-primary transition-transform focus:translate-y-0 focus:outline-2 focus:outline-offset-2 focus:outline-focus motion-reduce:transition-none"
        >
          Skip to main content
        </a>
        <UmamiAnalytics />
        <ShopProvider initialSession={session}>
          <div className="flex min-h-screen w-full flex-col">
            <header className="sticky top-0 z-50 w-full border-b border-border bg-surface">
              <div className="mx-auto grid w-full max-w-content grid-cols-[auto_minmax(0,1fr)_auto] items-center gap-x-3 gap-y-4 px-4 py-5 sm:gap-x-8 xl:grid-cols-[auto_auto_minmax(16rem,36rem)_minmax(0,1fr)] xl:gap-x-16 xl:py-6">
                <Link
                  href="/"
                  aria-label="MiniStore home"
                  className="col-start-2 row-start-1 inline-flex shrink-0 -translate-y-[3px] justify-self-center self-center text-text no-underline focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-focus xl:col-start-1 xl:mr-4 xl:justify-self-start"
                >
                  <BrandLogo />
                </Link>

                <ProductNav />

                <HeaderSearch />

                <HeaderNav />
              </div>
            </header>

            <main id="main-content" className="w-full flex-1">{children}</main>

            <SiteFooter />
            <BackToTopButton />
          </div>
          <BasketDrawer />
        </ShopProvider>
      </body>
    </html>
  );
}
