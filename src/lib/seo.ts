import type { Metadata } from "next";

export const SITE_URL = "https://alistron.in";
export const SITE_NAME = "Alistron";
export const CONTACT_EMAIL = "contact@alistron.in";
export const CONTACT_PHONES = ["+91-9319836470", "+91-8434691751"];

// Search phrases the site should rank for. Pages add their own on top.
export const CORE_KEYWORDS = [
  "Alistron",
  "robotics lab for schools",
  "STEM lab for schools",
  "robotics STEM education",
  "school robotics lab setup",
  "Arduino workshops for schools",
  "robotics workshops for students",
  "STEM teacher training",
  "robotics development",
  "IoT product development",
  "embedded systems development",
  "Bionics",
  "assistive technology",
  "India",
];

type PageSeo = {
  title: string;
  description: string;
  /** Route with leading and trailing slash, e.g. "/stem/" (trailingSlash is on). */
  path: string;
  keywords?: string[];
};

// app/opengraph-image.jpg, exported at this path.
const SHARE_IMAGE = { url: "/opengraph-image.jpg", width: 1200, height: 630, alt: "Alistron" };

/**
 * Per-page metadata with a canonical URL and matching Open Graph / Twitter
 * tags. Open Graph is replaced (not merged) per page in Next.js, which drops
 * the root share image, so every page sets it again here.
 */
export function pageMetadata({ title, description, path, keywords = [] }: PageSeo): Metadata {
  return {
    title,
    description,
    keywords: [...keywords, ...CORE_KEYWORDS],
    alternates: { canonical: path },
    openGraph: {
      title,
      description,
      url: path,
      siteName: SITE_NAME,
      locale: "en_IN",
      type: "website",
      images: [SHARE_IMAGE],
    },
    twitter: {
      card: "summary_large_image",
      title,
      description,
      images: [SHARE_IMAGE.url],
    },
  };
}

/** Serialises structured data for a <script type="application/ld+json"> tag. */
export function jsonLd(data: object): { __html: string } {
  // Escape "<" so no string in the data can close the script tag.
  return { __html: JSON.stringify(data).replace(/</g, "\\u003c") };
}

export const ORGANIZATION_ID = `${SITE_URL}/#organization`;

export const organizationJsonLd = {
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": ["Organization", "EducationalOrganization"],
      "@id": ORGANIZATION_ID,
      name: "Alistron",
      alternateName: ["Alistron STEM", "Alistron Bionics"],
      url: `${SITE_URL}/`,
      logo: `${SITE_URL}/icon.svg`,
      image: `${SITE_URL}/opengraph-image.jpg`,
      description:
        "Alistron sets up robotics and STEM labs for schools, runs Arduino and robotics workshops and teacher training, and develops robotics, IoT and assistive (bionics) technology.",
      email: CONTACT_EMAIL,
      telephone: CONTACT_PHONES[0],
      areaServed: { "@type": "Country", name: "India" },
      address: { "@type": "PostalAddress", addressCountry: "IN" },
      contactPoint: CONTACT_PHONES.map((telephone) => ({
        "@type": "ContactPoint",
        contactType: "sales",
        telephone,
        email: CONTACT_EMAIL,
        areaServed: "IN",
        availableLanguage: ["en"],
      })),
      knowsAbout: [
        "Robotics education",
        "STEM labs for schools",
        "Arduino",
        "Robotics development",
        "Internet of Things",
        "Embedded systems",
        "Bionics",
        "Assistive technology",
      ],
    },
    {
      "@type": "WebSite",
      "@id": `${SITE_URL}/#website`,
      url: `${SITE_URL}/`,
      name: SITE_NAME,
      inLanguage: "en-IN",
      publisher: { "@id": ORGANIZATION_ID },
    },
  ],
};

/** BreadcrumbList for detail pages; items are [name, path] from the home page down. */
export function breadcrumbJsonLd(items: [string, string][]) {
  return {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: [["Home", "/"] as [string, string], ...items].map(([name, path], i) => ({
      "@type": "ListItem",
      position: i + 1,
      name,
      item: `${SITE_URL}${path}`,
    })),
  };
}
