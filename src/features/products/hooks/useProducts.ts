import { useEffect, useState } from "react";
import type { CatalogueResult } from "../utils/catalogue-query";
import type { Product } from "@/types";

export function useProducts() {
  const [products, setProducts] = useState<Product[]>([]);
  const [loading, setLoading] = useState<boolean>(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();

    const run = async () => {
      try {
        setLoading(true);
        setError(null);

        const data: Product[] = [];
        for (let page = 1; ; page++) {
          const response = await fetch(`/api/products?pageSize=48&page=${page}`, { signal: controller.signal });
          if (!response.ok) throw new Error("Failed to load products");
          const result: CatalogueResult = await response.json();
          data.push(...result.items);
          if (page >= result.totalPages) break;
        }

        if (!controller.signal.aborted) setProducts(data);
      } catch (e: unknown) {
        if (!controller.signal.aborted) {
          const message =
            e instanceof Error ? e.message : "Failed to load products";
          setError(message);
        }
      } finally {
        if (!controller.signal.aborted) setLoading(false);
      }
    };

    run();

    return () => {
      controller.abort();
    };
  }, []);

  return { products, loading, error };
}