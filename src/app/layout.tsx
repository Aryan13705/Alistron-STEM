import type { Metadata, Viewport } from "next";
import { Geist, Michroma } from "next/font/google";
import "./globals.css";
import Navbar from "@/components/Navbar";
import Footer from "@/components/Footer";
import { CORE_KEYWORDS, SITE_NAME, SITE_URL, jsonLd, organizationJsonLd } from "@/lib/seo";

/* Text face for the whole site. */
const geist = Geist({
  subsets: ["latin"],
  display: "swap",
  variable: "--font-geist",
});

/* Wide geometric display face used only for the ALISTRON wordmark. */
const michroma = Michroma({
  weight: "400",
  subsets: ["latin"],
  display: "swap",
  variable: "--font-michroma",
});

export const viewport: Viewport = {
  themeColor: "#070C15",
};

const homeTitle = "Alistron | Robotics & STEM Labs for Schools, Robotics & IoT Development";
const homeDescription =
  "Alistron sets up robotics and STEM labs for schools in India, runs Arduino and robotics workshops and teacher training, and develops robotics, IoT and bionics technology.";

export const metadata: Metadata = {
  metadataBase: new URL(SITE_URL),
  title: homeTitle,
  description: homeDescription,
  applicationName: SITE_NAME,
  keywords: CORE_KEYWORDS,
  authors: [{ name: "Alistron Engineering Team", url: SITE_URL }],
  creator: "Alistron",
  publisher: "Alistron",
  category: "education",
  alternates: { canonical: "/" },
  robots: {
    index: true,
    follow: true,
    googleBot: { index: true, follow: true, "max-image-preview": "large", "max-snippet": -1 },
  },
  openGraph: {
    title: homeTitle,
    description: homeDescription,
    url: "/",
    siteName: SITE_NAME,
    locale: "en_IN",
    type: "website",
  },
  twitter: {
    card: "summary_large_image",
    title: homeTitle,
    description: homeDescription,
  },
  // Search Console / Bing Webmaster ownership tags, set at build time when available.
  verification: {
    google: process.env.NEXT_PUBLIC_GOOGLE_SITE_VERIFICATION || undefined,
    other: process.env.NEXT_PUBLIC_BING_SITE_VERIFICATION
      ? { "msvalidate.01": process.env.NEXT_PUBLIC_BING_SITE_VERIFICATION }
      : undefined,
  },
};

export default function RootLayout({
  children,
}: Readonly<{
  children: React.ReactNode;
}>) {
  return (
    <html lang="en-IN" className={`${geist.variable} ${michroma.variable}`}>
      <body>
        <script type="application/ld+json" dangerouslySetInnerHTML={jsonLd(organizationJsonLd)} />
        <Navbar />
        <main id="main-content" style={{ flexGrow: 1 }}>
          {children}
        </main>
        <Footer />
      </body>
    </html>
  );
}
