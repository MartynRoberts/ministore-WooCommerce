"use client";

import { useEffect, useRef } from "react";
import { trackEvent } from "@/lib/analytics";

export default function ViewEvent({ name, productId }: { name: string; productId?: number }) {
  const last = useRef("");
  useEffect(() => {
    const key = name + productId;
    const send = () => {
      if (last.current === key) return true;
      if (!trackEvent(name, productId ? { product_id: productId } : undefined)) return false;
      last.current = key;
      return true;
    };
    if (send() || !process.env.NEXT_PUBLIC_UMAMI_WEBSITE_ID) return;
    const timer = window.setInterval(() => { if (send()) window.clearInterval(timer); }, 250);
    const stop = window.setTimeout(() => window.clearInterval(timer), 10000);
    return () => {
      window.clearInterval(timer);
      window.clearTimeout(stop);
    };
  }, [name, productId]);
  return null;
}
