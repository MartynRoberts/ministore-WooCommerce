"use client";

import { useActionState } from "react";
import { cancelOrder } from "../actions/orders";
import { Button } from "@/components/ui/Button";
import { StatusMessage } from "@/components/ui/Layout";

export default function OrderControls({ id }: { id: string }) {
  const [state, action, pending] = useActionState(cancelOrder, {});
  return (
    <form action={action} className="mt-5 space-y-2">
      <input type="hidden" name="id" value={id} />
      <Button type="submit" loading={pending} loadingLabel="Cancelling order" variant="secondary">
        Cancel order
      </Button>
      {state.error && <StatusMessage role="alert">{state.error}</StatusMessage>}
    </form>
  );
}
