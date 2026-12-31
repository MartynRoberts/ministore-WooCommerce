"use server";

import { basketReviewKey } from "@/features/basket/utils/basket";
import { revalidatePath } from "next/cache";
import { redirect } from "next/navigation";
import { purchase } from "../purchase";
import { CheckoutValidationError } from "../utils/checkout";
import { getCurrentSessionId, getShopSession } from "@/features/shop/actions/shop";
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

export async function placeOrder(_previous: CheckoutState, form: FormData): Promise<CheckoutState> {
  const session = await getCurrentSessionId();
  if (!session) return { error: "Session expired. Return to your basket." };
  let result;
  try {
    result = await purchase(session, form);
  } catch (error) {
    if (error instanceof CheckoutValidationError) return { fieldErrors: error.fieldErrors, error: error.message };
    return { error: "We cannot confirm your order yet. Check your orders before trying again." };
  }
  revalidatePath("/", "layout");
  if ("id" in result) redirect("/orders/" + result.id);
  return { error: result.error };
}
