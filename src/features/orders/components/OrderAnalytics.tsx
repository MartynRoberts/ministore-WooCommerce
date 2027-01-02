"use client";

import { useEffect } from "react";
import { trackEvent } from "@/lib/analytics";

export default function OrderAnalytics({
  orderId,
  paid,
  itemCount,
  deliveryMethod,
  paymentStatus,
}: {
  orderId: string;
  paid: boolean;
  itemCount: number;
  deliveryMethod: string;
  paymentStatus: string;
}) {
  useEffect(() => {
    const storageKey = `ministore:analytics:order:${orderId}`;
    const send = () => {
      try {
        if (!sessionStorage.getItem(storageKey)) {
          if (!trackEvent("order_placed", { item_count: itemCount, delivery_method: deliveryMethod, payment_status: paymentStatus })) return false;
          sessionStorage.setItem(storageKey, "1");
        }
        if (paid && !sessionStorage.getItem(storageKey + ":paid")) {
          if (!trackEvent("payment_confirmed")) return false;
          sessionStorage.setItem(storageKey + ":paid", "1");
        }
      } catch {
        // Skip tracking when the browser blocks the duplicate guard.
      }
      return true;
    };
    if (send()) return;
    const interval = window.setInterval(() => {
      if (send()) window.clearInterval(interval);
    }, 250);
    const timeout = window.setTimeout(() => window.clearInterval(interval), 10000);
    return () => {
      window.clearInterval(interval);
      window.clearTimeout(timeout);
    };
  }, [deliveryMethod, itemCount, orderId, paymentStatus, paid]);

  return null;
}
