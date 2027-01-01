import { getContent } from "@/lib/content";
import { getStore } from "@/lib/seo/store";
import { help, metadata } from "@/lib/seo/model";
import { policies } from "@/lib/seo/graph";
import SearchGraph from "../_components/SearchGraph";

export async function generateMetadata() {
  const store = await getStore();
  return metadata(store, help(store));
}

export default async function HelpPage() {
  const [{ business, faqs }, store] = await Promise.all([getContent(), getStore()]);
  const { returns, shipping } = policies(store);
  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-12">
      <SearchGraph store={store} page={help(store)} />
      <h1 className="text-3xl font-bold">{business.name} help</h1>
      {business.summary && <p>{business.summary}</p>}
      <h2 className="text-2xl font-bold">Contact us</h2>
      {business.email && (
        <a className="underline" href={`mailto:${business.email}`}>
          {business.email}
        </a>
      )}
      {business.phone && <p>{business.phone}</p>}
      {!business.phone && !business.email && (
        <p>Contact details are currently unavailable.</p>
      )}
      {Object.entries(store.organisation.locations).map(([id, place]) => (
        <section key={id}>
          <h2 className="text-2xl font-bold">{place.name}</h2>
          <p>{[place.address.streetAddress, place.address.addressLocality, place.address.addressRegion,
            place.address.postalCode, place.address.addressCountry].filter(Boolean).join(", ")}</p>
          {place.telephone && <p>{place.telephone}</p>}
          {place.openingHours?.map(hours => <p key={hours}>{hours}</p>)}
        </section>
      ))}
      {(returns || shipping) && <section id="policies">
        <h2 className="text-2xl font-bold">Shop policies ({store.global.country})</h2>
        {returns && <p>Free returns by post within {returns.merchantReturnDays} days.</p>}
        {shipping && <p>Delivery GBP {shipping.shippingRate.value.toFixed(2)}. Handling {store.global.handling} days, transit {store.global.transit} days.</p>}
      </section>}
      <h2 id="faqs" className="scroll-mt-48 text-2xl font-bold">
        Frequently asked questions
      </h2>
      {!faqs.length && <p>Answers are currently unavailable.</p>}
      {faqs.map(({ question, answer }, index) => (
        <details
          key={index}
          className="rounded-lg border border-border bg-surface p-4"
        >
          <summary className="cursor-pointer font-semibold">{question}</summary>
          <p className="mt-4 whitespace-pre-line">{answer}</p>
        </details>
      ))}
    </div>
  );
}
