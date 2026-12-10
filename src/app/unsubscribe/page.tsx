import UnsubscribeCard from "@/components/UnsubscribeCard";
import { pageMetadata } from "@/lib/seo";

export const metadata = {
  ...pageMetadata({
    title: "Unsubscribe | Alistron",
    description: "Unsubscribe from the Alistron mailing list.",
    path: "/unsubscribe/",
    keywords: [],
  }),
  // Utility page reached from email links; keep it out of search results.
  robots: { index: false, follow: false },
};

export default function UnsubscribePage() {
  return (
    <section
      className="section"
      style={{ background: "var(--color-slate-50)", minHeight: "70vh", display: "flex", alignItems: "center" }}
    >
      <div className="container" style={{ maxWidth: "560px" }}>
        <UnsubscribeCard />
      </div>
    </section>
  );
}
