"use server";

import { basketReviewKey } from "@/features/basket/utils/basket";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { getShopSession } from "@/features/shop/actions/shop";
import type { CheckoutState } from "../utils/checkout";

export async function beginCheckout(_previous: CheckoutState, form: FormData): Promise<CheckoutState> {
  try {
    const { basket } = await getShopSession();
    if (form.get("review") !== basketReviewKey(basket)) {
      revalidatePath("/", "layout");
      return { error: "Your basket has changed. Review the updated quantities and prices before continuing." };
    }
    if (!basket.canCheckout) {
      revalidatePath("/", "layout");
      return { error: "Check your basket. Some items or delivery options are unavailable." };
    }
  } catch {
    return { error: "We cannot verify your basket. Please try again shortly." };
  }
  revalidatePath("/", "layout");
  redirect("/checkout");
}
