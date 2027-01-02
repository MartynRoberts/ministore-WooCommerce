import { graph } from "@/lib/seo/graph";
import type { Store, Page } from "@/lib/seo/model";

export default function SearchGraph({ store, page }: { store: Store; page: Page }) {
  return <script type="application/ld+json" dangerouslySetInnerHTML={{
    __html: JSON.stringify(graph(store, page)).replace(/</g, "\\u003c"),
  }} />;
}
