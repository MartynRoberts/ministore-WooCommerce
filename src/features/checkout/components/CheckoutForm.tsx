"use client";

import { loadStripe } from "@stripe/stripe-js/pure";
import type { Stripe, StripeCardElement } from "@stripe/stripe-js";
import { confirmCard, placeOrder } from "../actions/checkout";
import { startTransition, useActionState, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useShop } from "@/features/shop/providers/ShopProvider";
import { Button } from "@/components/ui/Button";
import { Select, TextInput } from "@/components/ui/FormControls";
import { StatusMessage } from "@/components/ui/Layout";
import type { CheckoutState, CustomerField } from "../utils/checkout";
import { trackEvent } from "@/lib/analytics";
import {
  basketReviewKey, basketContentsKey,
  DELIVERY_METHODS,
  isDeliveryMethod,
  type BasketQuote,
} from "@/features/basket/utils/basket";
import { formatMoney } from "@/utils/money";
import OrderSummary from "@/features/orders/components/OrderSummary";
import { ChevronIcon } from "@/components/ui/ChevronIcon";

function DeliveryField({
  name,
  label,
  type = "text",
  autoComplete,
  minLength,
  maxLength,
  inputMode,
  pattern,
  help,
  state,
}: {
  name: CustomerField;
  label: string;
  type?: "text" | "email";
  autoComplete: string;
  minLength: number;
  maxLength: number;
  inputMode?: "email" | "text";
  pattern?: string;
  help?: string;
  state: CheckoutState;
}) {
  const error = state.fieldErrors?.[name];
  const descriptionId = `${name}-${error ? "error" : "help"}`;
  return (
    <div>
      <label htmlFor={name} className="mb-1.5 block font-medium">
        {label}{" "}
        <span aria-hidden="true" className="text-danger">
          *
        </span>
      </label>
      <TextInput
        id={name}
        name={name}
        type={type}
        autoComplete={autoComplete}
        inputMode={inputMode}
        required
        minLength={minLength}
        maxLength={maxLength}
        pattern={pattern}
        aria-invalid={Boolean(error)}
        aria-describedby={error || help ? descriptionId : undefined}
        className={
          error ? "border-danger focus:border-danger focus:ring-danger" : ""
        }
      />
      {error ? (
        <StatusMessage id={descriptionId} role="alert" className="mt-1 text-sm">
          {error}
        </StatusMessage>
      ) : help ? (
        <p id={descriptionId} className="mt-1 text-sm text-text-muted">
          {help}
        </p>
      ) : null}
    </div>
  );
}

export default function CheckoutForm({ quote, stripeKey }: { quote: BasketQuote; stripeKey?: string }) {
  const [payByCard, setPayByCard] = useState(false);
  const [cardError, setCardError] = useState("");
  const [ready, setReady] = useState(false);
  const field = useRef<HTMLDivElement>(null);
  const gateway = useRef<{ stripe: Stripe; card: StripeCardElement } | null>(null);

  useEffect(() => {
    if (!payByCard || !stripeKey) return;
    let disposed = false;
    const unavailable = () => {
      if (!disposed) setCardError("Could not load Stripe. Check your connection or choose cash on delivery.");
    };
    loadStripe(stripeKey).then(stripe => {
      if (disposed) return;
      if (!stripe || !field.current) return unavailable();
      const card = stripe.elements().create("card", { hidePostalCode: true });
      gateway.current = { stripe, card };
      card.on("ready", () => setReady(true));
      card.on("change", event => setCardError(event.error?.message ?? ""));
      card.mount(field.current);
    }).catch(unavailable);
    return () => {
      disposed = true;
      gateway.current?.card.destroy();
      gateway.current = null;
    };
  }, [payByCard, stripeKey]);
  const [expanded, setExpanded] = useState(false);
  const [code, setCode] = useState("");
  const { basket, pending: basketPending, setDelivery, setCoupon } = useShop();
  const basketChanged = basketContentsKey(basket.lines) !== basketContentsKey(quote.lines);
  const { discount, deliveryMethod } = basket;
  const [state, submit, submitting] = useActionState(async (_: CheckoutState, form: FormData): Promise<CheckoutState> => {
    if (!payByCard) return placeOrder({}, form);
    const provider = gateway.current;
    if (!ready || !provider) return { error: "Wait for the test card field to load." };
    const { stripe, card } = provider;
    try {
      const method = await stripe.createPaymentMethod({ type: "card", card });
      if (method.error) return { error: method.error.message ?? "Check your test card details." };
      form.set("card", method.paymentMethod.id);
    } catch {
      return { error: "Unable to reach Stripe. Please try again." };
    }
    const result = await placeOrder({}, form);
    if (!result.confirmation) return result;
    trackEvent("payment_initiated");
    const { id, clientSecret, nonce } = result.confirmation;
    let intent;
    try {
      const action = await stripe.handleNextAction({ clientSecret });
      if (action.paymentIntent?.status === "succeeded") {
        intent = action.paymentIntent.id;
      }
    } catch {
      // An interrupted challenge can still leave a pending order.
    }
    if (intent) await confirmCard(id, intent, nonce);
    else window.location.assign("/orders/" + id);
    return {};
  }, {});
  const deliveryNames = {
    standard: "Standard",
    premium: "Premium",
    "next-day": "Next day",
  };

  function checkCode() {
    if (!basketPending) void setCoupon(code);
  }

  return (
    <form
      onSubmit={event => {
        event.preventDefault();
        const form = new FormData(event.currentTarget);
        startTransition(() => submit(form));
      }}
      className="grid items-start gap-8 lg:grid-cols-5"
    >
      <input type="hidden" name="review" value={basketReviewKey(basket)} />
      <fieldset disabled={basketPending || submitting} className="contents">
        <section className="rounded-lg border border-border bg-surface p-4 sm:p-6 lg:col-span-3 lg:col-start-1 lg:row-start-1">
          <div className="mb-5 flex items-baseline justify-between gap-4">
            <h2 className="text-xl font-bold">Delivery details</h2>
            <p className="text-sm text-text-muted">
              <span className="text-danger">*</span> Required fields
            </p>
          </div>
          <div className="grid gap-4 sm:grid-cols-2">
            <div className="sm:col-span-2">
              <DeliveryField
                name="name"
                label="Full name"
                help="Include your first and last name."
                autoComplete="name"
                minLength={2}
                maxLength={100}
                state={state}
              />
            </div>
            <div className="sm:col-span-2">
              <DeliveryField
                name="email"
                label="Email address"
                type="email"
                inputMode="email"
                autoComplete="email"
                minLength={3}
                maxLength={254}
                help="Use a fictional address for this local demo."
                state={state}
              />
            </div>
            <div className="sm:col-span-2">
              <DeliveryField
                name="address"
                label="Address"
                autoComplete="street-address"
                minLength={5}
                maxLength={200}
                state={state}
              />
            </div>
            <DeliveryField
              name="city"
              label="Town or city"
              autoComplete="address-level2"
              minLength={2}
              maxLength={100}
              state={state}
            />
            <DeliveryField
              name="postcode"
              label="UK postcode"
              autoComplete="postal-code"
              minLength={5}
              maxLength={12}
              pattern="([Gg][Ii][Rr] ?0[Aa][Aa]|[A-Za-z]{1,2}[0-9][A-Za-z0-9]? ?[0-9][A-Za-z]{2})"
              help="For example, SW1A 1AA."
              state={state}
            />
          </div>
          <label htmlFor="deliveryMethod" className="mt-5 block font-medium">
            Delivery method
          </label>
          <Select
            id="deliveryMethod"
            name="deliveryMethod"
            value={deliveryMethod}
            onChange={(event) => {
              const method = event.target.value;
              if (isDeliveryMethod(method)) {
                setDelivery(method);
                trackEvent("delivery_select", { method });
              }
            }}
            className="mt-1.5 w-full"
          >
            {DELIVERY_METHODS.map((method) => {
              const delivery = basket.rates?.[method];
              if (delivery === undefined) return null;
              return (
                <option key={method} value={method}>
                  {deliveryNames[method]} —{" "}
                  {delivery ? formatMoney(delivery, quote.currency) : "Free"}
                </option>
              );
            })}
          </Select>
        </section>
        <div className="grid gap-3 lg:sticky lg:top-32 lg:col-span-2 lg:col-start-4 lg:row-span-4 lg:row-start-1">
          <div className="rounded-lg border border-border bg-surface">
            <button
              type="button"
              aria-expanded={expanded}
              aria-controls="checkout-discount-panel"
              onClick={() => setExpanded((value) => !value)}
              className="flex w-full items-center justify-between gap-3 rounded-lg px-4 py-3 text-left text-sm font-semibold hover:bg-surface-muted focus-visible:outline-2 focus-visible:outline-focus"
            >
              <span className="flex items-center gap-2">
                <svg
                  aria-hidden="true"
                  viewBox="0 0 24 24"
                  fill="none"
                  stroke="currentColor"
                  strokeWidth="1.6"
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  className="h-4 w-4"
                >
                  <path d="M20 14 14 20 4 10V4h6l10 10Z" />
                  <path d="M8 8h.01" />
                </svg>
                {discount
                  ? `Discount code ${discount.code}`
                  : "Have a discount code?"}
              </span>
              <ChevronIcon direction={expanded ? "up" : "down"} />
            </button>
            <div
              id="checkout-discount-panel"
              inert={!expanded}
              className={`grid transition-[grid-template-rows] duration-200 ease-out motion-reduce:transition-none ${expanded ? "grid-rows-[1fr]" : "grid-rows-[0fr]"}`}
            >
              <div className="min-h-0 overflow-hidden">
                <div className="space-y-2 px-4 pb-4 pt-1">
                  <label htmlFor="discountCodeInput" className="sr-only">
                    Discount code
                  </label>
                  <div className="flex items-start gap-2">
                    <TextInput
                      id="discountCodeInput"
                      value={discount?.code ?? code}
                      onChange={(event) => {
                        setCode(event.target.value);
                      }}
                      onKeyDown={(event) => {
                        if (event.key === "Enter") {
                          event.preventDefault();
                          if (!discount) checkCode();
                        }
                      }}
                      placeholder="e.g. mini-five"
                      maxLength={32}
                      autoComplete="off"
                      readOnly={Boolean(discount)}
                      className="min-w-0 flex-1"
                    />
                    {discount ? (
                      <Button
                        variant="secondary"
                        onClick={() => {
                          void setCoupon(null);
                          setCode("");
                        }}
                      >
                        Remove
                      </Button>
                    ) : (
                      <Button
                        variant="secondary"
                        onClick={checkCode}
                        loading={basketPending}
                        loadingLabel="Checking discount code"
                        disabled={basketPending}
                      >
                        Apply
                      </Button>
                    )}
                  </div>
                  {discount && (
                    <p
                      role="status"
                      className="text-sm font-medium text-success"
                    >
                      {discount.code} applied. You saved{" "}
                      {formatMoney(discount.amount, quote.currency)}.
                    </p>
                  )}
                </div>
              </div>
            </div>
          </div>
          <OrderSummary quote={basket} />
          {basketChanged && !basketPending && (
            <StatusMessage role="status" className="text-sm">
              Your basket has changed.{" "}
              <Link href="/basket" className="underline">
                Return to your basket
              </Link>{" "}
              to check availability.
            </StatusMessage>
          )}
        </div>
        <section className="grid gap-5 rounded-lg border border-border bg-surface p-4 sm:p-6 lg:col-span-3 lg:col-start-1">
          <h2 className="text-xl font-bold">Payment</h2>
          <input type="hidden" name="method" value={payByCard ? "stripe" : "cod"} />
          {stripeKey && (
            <fieldset className="grid gap-3">
              <legend className="sr-only">Payment method</legend>
              <label className="flex items-center gap-2">
                <input type="radio" name="choice" value="cod" checked={!payByCard}
                  onChange={() => { setPayByCard(false); setReady(false); setCardError(""); }} />
                Cash on delivery
              </label>
              <label className="flex items-center gap-2">
                <input type="radio" name="choice" value="stripe" checked={payByCard}
                  onChange={() => setPayByCard(true)} />
                Stripe test card
              </label>
            </fieldset>
          )}
          {payByCard ? (
            <div className="grid gap-3">
              <p className="text-sm text-text-muted">Sandbox only. Use a Stripe test card and fictional details. No real money will be taken.</p>
              <div ref={field} className="min-h-12 rounded-md border border-border bg-white p-3" />
              {cardError ? <StatusMessage role="alert">{cardError}</StatusMessage>
                : !ready && <p role="status">Loading secure card field...</p>}
            </div>
          ) : (
            <p className="text-sm text-text-muted">
              Cash on delivery. The total is due on delivery. This local demo takes no payment and ships no goods.
            </p>
          )}
        </section>
        {state.error && <StatusMessage role="alert" className="lg:col-span-3 lg:col-start-1">
          {state.error} <Link href="/orders" className="underline">View your orders</Link>
        </StatusMessage>}
        <Button type="submit" loading={submitting} loadingLabel="Placing order"
          disabled={(payByCard && !ready) || basketChanged || basketPending || !basket.canCheckout} size="lg" className="lg:col-span-3 lg:col-start-1">
          {payByCard ? "Pay " + formatMoney(basket.total) + " with test card" : "Place order"}
        </Button>
      </fieldset>
    </form>
  );
}
