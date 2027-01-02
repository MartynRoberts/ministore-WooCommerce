"use client";

import { useState } from "react";
import { formatGBP } from "@/utils/money";
import { useShop } from "@/features/shop/providers/ShopProvider";

import { getVariants, type BasketProduct } from "@/features/basket/utils/basket";
import { Button } from "@/components/ui/Button";
import AddToBasketButton from "@/features/basket/components/AddToBasketButton";
import FavouriteButton from "@/features/favourites/components/FavouriteButton";

export default function ProductActions({
  product,
  initialSize,
  available = true,
}: {
  product: BasketProduct;
  initialSize?: string;
  available?: boolean;
}) {
  const { addToBasket, toggleFavourite, favourites } = useShop();
  const isFavourite = favourites.includes(product.id);

  const variants = getVariants(product);
  const isClothing = variants.length > 1 || variants[0].label !== "Standard";

  const [selectedSize, setSelectedSize] = useState<string | null>(() => variants.find(option => option.label === initialSize && option.stock !== 0)?.id ?? null);

  const choice = variants.find(option => option.id === selectedSize && option.stock !== 0);

  return (
    <div className="mt-4">
      {/* Size selector */}
      {isClothing && (
        <div className="mb-4">
          <p className="mb-2 font-medium" aria-live="polite">
            Size{choice?.price !== undefined && choice.price !== product.price && ` · ${choice.label} ${formatGBP(choice.price)}`}
          </p>

          <div className="flex justify-start gap-2">
            {variants.map(({ id: variantId, label: size, stock }) => {
              const selected = selectedSize === variantId;

              return (
                <Button
                  variant={selected ? "primary" : "secondary"}
                  size="sm"
                  key={size}
                  disabled={stock === 0}
                  aria-pressed={selected}
                  onClick={() => setSelectedSize(variantId)}
                  className="mb-8 h-10 w-12 px-0"
                >
                  {size}
                </Button>
              );
            })}
          </div>
        </div>
      )}

      {/* Action buttons */}
      <div className="flex items-center gap-3">
        <AddToBasketButton
          size="lg"
          onAdd={() => addToBasket(product, selectedSize ?? variants[0].id)}
          available={available}
          disabled={isClothing && !choice}
          className="mb-8 flex-1"
        />

        <FavouriteButton
          isFavourite={isFavourite}
          onToggle={() => toggleFavourite(product.id, product.title)}
          className="mb-8 h-14 w-14"
          iconClassName="h-7 w-7"
        />
      </div>
    </div>
  );
}
