"use client";

import { useActionState } from "react";
import { basketReviewKey } from "@/features/basket/utils/basket";
import { useShop } from "@/features/shop/providers/ShopProvider";
import { beginCheckout } from "../actions/checkout";
import { Button } from "@/components/ui/Button";
import { StatusMessage } from "@/components/ui/Layout";

export default function CheckoutButton({ disabled = false, label = "Continue to checkout" }: { disabled?: boolean; label?: string }) {
  const { basket } = useShop();
  const [state, action, pending] = useActionState(beginCheckout, {});

  return (
    <form action={action}>
      <input type="hidden" name="review" value={basketReviewKey(basket)} />
      <Button type="submit" loading={pending} loadingLabel="Checking basket" disabled={disabled} size="lg" className="w-full" data-umami-event="checkout_begin">
        {label}
      </Button>
      {state.error && <StatusMessage role="alert" className="mt-3 text-sm">{state.error}</StatusMessage>}
    </form>
  );
}
