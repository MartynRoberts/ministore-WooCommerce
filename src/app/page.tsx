import { getContent, homepage } from "@/lib/content";
import Link from "next/link";
import { api } from "@/lib/api";
import ProductScroller from "@/features/products/components/ProductScroller";
import { buttonStyles } from "@/components/ui/Button";
import { BrandLogo } from "@/components/ui/BrandLogo";
import CategoryScroller from "@/features/products/components/CategoryScroller";
import CategoryContentSpots from "@/features/products/components/CategoryContentSpots";
import type { Metadata } from "next";
import Image from "next/image";

export const metadata: Metadata = {
  title: { absolute: "Mini Store | Ecommerce Portfolio Demo" },
  alternates: { canonical: "/" },
};

export default async function HomePage() {
  const [products, content] = await Promise.all([
    api.getProducts(),
    getContent(),
  ]);
  const home = homepage(content.home, products);
  const popularCategories = home.categories.map((slug) => {
    const categoryProduct = products.find(
      (product) => product.category === slug,
    )!;
    return {
      slug,
      title: slug
        .replaceAll("-", " ")
        .replace(/\b\w/g, (letter) => letter.toUpperCase()),
      image: categoryProduct.images?.[0] ?? categoryProduct.image,
    };
  });

  return (
    <div className="pb-16">
      <section
        aria-label="Mini Store"
        className="relative mb-8 min-h-[clamp(28rem,65vh,50rem)] overflow-hidden [clip-path:inset(0)]"
      >
        <Image
          src={home.hero}
          alt=""
          width={1920}
          height={1080}
          sizes="100vw"
          quality={70}
          preload
          fetchPriority="high"
          className="fixed inset-0 h-screen w-full object-cover object-center"
        />
        <div className="absolute inset-0 bg-overlay" />

        <div className="absolute inset-0 flex flex-col items-center justify-center text-center text-on-primary">
          <h1>
            <span className="sr-only">Mini Store</span>
            <BrandLogo size="hero" />
          </h1>
          <p className="mt-6 text-lg">{home.tagline}</p>
          <Link
            href={home.destination}
            data-umami-event="hero_shop_select"
            className={buttonStyles({ size: "lg", className: "mt-6" })}
          >
            {home.button}
          </Link>
        </div>
      </section>

      <div className="mx-auto w-full max-w-content px-4">
        <CategoryScroller
          categories={popularCategories}
          title={home.popular}
          button={home.categoryButton}
        />
        <CategoryContentSpots
          spots={home.tiles}
          title={home.promotions}
          button={home.shop}
        />

        <ProductScroller
          title={home.featured}
          products={home.products}
          viewAllHref={home.viewDestination}
          viewAllLabel={home.view}
        />
      </div>
    </div>
  );
}
