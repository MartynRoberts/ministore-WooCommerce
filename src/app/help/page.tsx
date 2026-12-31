import { getContent } from "@/lib/content";

export const metadata = { title: "Help", alternates: { canonical: "/help" } };

export default async function HelpPage() {
  const { business, faqs } = await getContent();
  return (
    <div className="mx-auto max-w-3xl space-y-6 px-4 py-12">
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
