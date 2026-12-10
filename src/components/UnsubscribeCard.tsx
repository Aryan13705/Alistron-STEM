"use client";

import { useState } from "react";
import Link from "next/link";
import { Check, MailX } from "lucide-react";

export default function UnsubscribeCard() {
  const [unsubscribed, setUnsubscribed] = useState(false);

  return (
    <div
      className="card"
      aria-live="polite"
      style={{
        padding: "2.75rem 2rem",
        textAlign: "center",
        display: "flex",
        flexDirection: "column",
        alignItems: "center",
        gap: "1rem",
      }}
    >
      {unsubscribed ? (
        <>
          <div
            aria-hidden="true"
            style={{
              width: "64px",
              height: "64px",
              borderRadius: "50%",
              backgroundColor: "#F0FDF4",
              border: "1px solid #BBF7D0",
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
            }}
          >
            <Check size={32} color="#16A34A" strokeWidth={2.5} />
          </div>
          <h2 style={{ fontSize: "1.5rem", color: "var(--color-navy-900)", margin: 0 }}>
            You have been unsubscribed
          </h2>
          <p style={{ color: "var(--color-slate-600)", fontSize: "0.95rem", margin: 0, maxWidth: "420px" }}>
            You have been unsubscribed from the Alistron mailing list and won&apos;t receive any more emails from us.
          </p>
          <Link href="/" className="btn btn-outline" style={{ marginTop: "0.5rem" }}>
            Back to Homepage
          </Link>
        </>
      ) : (
        <>
          <div
            aria-hidden="true"
            style={{
              width: "64px",
              height: "64px",
              borderRadius: "50%",
              backgroundColor: "var(--brand-blue-tint)",
              display: "flex",
              alignItems: "center",
              justifyContent: "center",
            }}
          >
            <MailX size={30} color="var(--brand-blue)" />
          </div>
          <h2 style={{ fontSize: "1.5rem", color: "var(--color-navy-900)", margin: 0 }}>
            Unsubscribe from our emails
          </h2>
          <p style={{ color: "var(--color-slate-600)", fontSize: "0.95rem", margin: 0, maxWidth: "420px" }}>
            Click the button below to stop receiving emails from the Alistron mailing list.
          </p>
          <button
            type="button"
            className="btn btn-brand"
            onClick={() => setUnsubscribed(true)}
            style={{ marginTop: "0.5rem" }}
          >
            Unsubscribe
          </button>
        </>
      )}
    </div>
  );
}
