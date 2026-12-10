"use client";

import { useEffect, useRef, useState } from "react";
import { useSearchParams } from "next/navigation";
import { Send, Check, AlertCircle, Loader2 } from "lucide-react";
import { withBasePath } from "@/lib/basePath";

// Static hosts without a backend (GitHub Pages) post to the HelioHost endpoint instead.
const CONTACT_ENDPOINT = process.env.NEXT_PUBLIC_CONTACT_ENDPOINT || withBasePath("/api/contact");
// Give up instead of leaving the button spinning if the server never answers.
const SUBMIT_TIMEOUT_MS = 45000;

export default function ContactForm({ initialType }: { initialType?: "school" | "neurotech" | "general" }) {
  const searchParams = useSearchParams();
  // One form for every kind of enquiry. Links from other pages may add
  // ?type=school|neurotech; it only tags the email subject for the inbox.
  const queryType = searchParams.get("type");
  const enquiryType = queryType === "school" || queryType === "neurotech" ? queryType : initialType || "general";

  const [formData, setFormData] = useState({
    name: "",
    email: "",
    orgPhone: "",
    message: "",
    privacyConsent: false,
    website: "", // Honeypot spam field
  });

  const [status, setStatus] = useState<"idle" | "submitting" | "success" | "error">("idle");
  const [errorMessage, setErrorMessage] = useState("");
  const [confirmationQueued, setConfirmationQueued] = useState(false);
  const noticeRef = useRef<HTMLDivElement>(null);

  // The result notice sits above the fields; bring it into view after submitting.
  useEffect(() => {
    if (status === "success" || status === "error") {
      noticeRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
    }
  }, [status]);

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();

    if (!formData.name.trim() || !formData.email.trim() || !formData.message.trim()) {
      setStatus("error");
      setErrorMessage("Please complete all required fields (Name, Email, and Message).");
      return;
    }

    if (!formData.privacyConsent) {
      setStatus("error");
      setErrorMessage("Please acknowledge the Privacy Notice consent checkbox to submit your enquiry.");
      return;
    }

    setStatus("submitting");
    setErrorMessage("");

    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), SUBMIT_TIMEOUT_MS);

    try {
      const res = await fetch(CONTACT_ENDPOINT, {
        method: "POST",
        signal: controller.signal,
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({
          name: formData.name,
          email: formData.email,
          orgPhone: formData.orgPhone,
          enquiryType,
          message: formData.message,
          website: formData.website,
          privacyConsent: formData.privacyConsent,
        }),
      });

      const data = await res.json().catch(() => ({}));

      if (!res.ok || !data.success) {
        throw new Error(data.error || "We couldn't send your enquiry right now. Please email us at contact@alistron.in and we'll get back to you.");
      }

      setConfirmationQueued(Boolean(data.confirmationQueued));
      setStatus("success");
      setFormData({
        name: "",
        email: "",
        orgPhone: "",
        message: "",
        privacyConsent: false,
        website: "",
      });
    } catch (err: unknown) {
      setStatus("error");
      setErrorMessage(
        err instanceof DOMException && err.name === "AbortError"
          ? "This is taking too long. Please try again, or email us at contact@alistron.in."
          : err instanceof TypeError
          ? "Network error. Please check your connection, or email us at contact@alistron.in."
          : (err instanceof Error && err.message) || "Something went wrong. Please email us at contact@alistron.in."
      );
    } finally {
      clearTimeout(timeout);
    }
  };

  return (
    <div
      style={{
        backgroundColor: "var(--color-white)",
        border: "1px solid var(--color-slate-200)",
        borderRadius: "var(--radius-xl)",
        padding: "2.5rem 2rem",
        boxShadow: "var(--shadow-lg)",
      }}
    >
      <h3 style={{ fontSize: "1.5rem", marginBottom: "0.5rem", color: "var(--color-navy-900)" }}>
        Send an Enquiry
      </h3>
      <p style={{ color: "var(--color-slate-600)", fontSize: "0.925rem", marginBottom: "1.75rem" }}>
        One form for everything: school robotics &amp; STEM labs, workshops, robotics &amp; IoT development, bionics, or any other question. We&apos;ll route it to the right person.
      </p>

      <div ref={noticeRef} aria-live="polite">
      {/* Success Notification */}
      {status === "success" && (
        <div
          style={{
            backgroundColor: "#F0FDF4",
            border: "1px solid #BBF7D0",
            borderRadius: "var(--radius-md)",
            padding: "1.25rem",
            marginBottom: "1.75rem",
            display: "flex",
            gap: "0.875rem",
            alignItems: "flex-start",
          }}
        >
          <Check size={22} color="#16A34A" style={{ flexShrink: 0, marginTop: "0.1rem" }} />
          <div>
            <h4 style={{ color: "#15803D", fontSize: "1.05rem", marginBottom: "0.25rem" }}>
              Thank you, your enquiry has been sent.
            </h4>
            <p style={{ color: "#166534", fontSize: "0.875rem", margin: 0 }}>
              Thank you for reaching out to Alistron. Our team has received your enquiry and will respond to your provided email address shortly.
              {confirmationQueued && " You will receive an email confirmation shortly."}
            </p>
          </div>
        </div>
      )}

      {/* Error Notification */}
      {status === "error" && (
        <div
          style={{
            backgroundColor: "#FEF2F2",
            border: "1px solid #FECACA",
            borderRadius: "var(--radius-md)",
            padding: "1rem 1.25rem",
            marginBottom: "1.75rem",
            display: "flex",
            gap: "0.75rem",
            alignItems: "center",
          }}
        >
          <AlertCircle size={20} color="#DC2626" style={{ flexShrink: 0 }} />
          <p role="alert" style={{ color: "#991B1B", fontSize: "0.875rem", margin: 0 }}>{errorMessage}</p>
        </div>
      )}
      </div>

      {/* Form Elements */}
      <form onSubmit={handleSubmit} style={{ display: "flex", flexDirection: "column", gap: "1.25rem" }}>
        {/* Honeypot hidden input */}
        <div style={{ display: "none" }} aria-hidden="true">
          <input
            type="text"
            name="website"
            tabIndex={-1}
            autoComplete="off"
            value={formData.website}
            onChange={(e) => setFormData({ ...formData, website: e.target.value })}
          />
        </div>

        {/* Full Name */}
        <div>
          <label
            htmlFor="form-name"
            style={{ display: "block", fontSize: "0.875rem", fontWeight: 600, color: "var(--color-slate-800)", marginBottom: "0.375rem" }}
          >
            Full Name <span style={{ color: "#DC2626" }}>*</span>
          </label>
          <input
            id="form-name"
            type="text"
            required
            placeholder="Your full name"
            value={formData.name}
            onChange={(e) => setFormData({ ...formData, name: e.target.value })}
            style={{
              width: "100%",
              padding: "0.75rem 1rem",
              borderRadius: "var(--radius-md)",
              border: "1px solid var(--color-slate-300)",
              fontSize: "0.95rem",
              backgroundColor: "var(--color-white)",
            }}
          />
        </div>

        {/* Email Address */}
        <div>
          <label
            htmlFor="form-email"
            style={{ display: "block", fontSize: "0.875rem", fontWeight: 600, color: "var(--color-slate-800)", marginBottom: "0.375rem" }}
          >
            Email Address <span style={{ color: "#DC2626" }}>*</span>
          </label>
          <input
            id="form-email"
            type="email"
            required
            placeholder="you@example.com"
            value={formData.email}
            onChange={(e) => setFormData({ ...formData, email: e.target.value })}
            style={{
              width: "100%",
              padding: "0.75rem 1rem",
              borderRadius: "var(--radius-md)",
              border: "1px solid var(--color-slate-300)",
              fontSize: "0.95rem",
              backgroundColor: "var(--color-white)",
            }}
          />
        </div>

        {/* Organization / Phone */}
        <div>
          <label
            htmlFor="form-org"
            style={{ display: "block", fontSize: "0.875rem", fontWeight: 600, color: "var(--color-slate-800)", marginBottom: "0.375rem" }}
          >
            Organisation / Phone Number <span style={{ color: "var(--color-slate-500)", fontWeight: 400 }}>(optional)</span>
          </label>
          <input
            id="form-org"
            type="text"
            placeholder="School, company or institution, and/or phone number"
            value={formData.orgPhone}
            onChange={(e) => setFormData({ ...formData, orgPhone: e.target.value })}
            style={{
              width: "100%",
              padding: "0.75rem 1rem",
              borderRadius: "var(--radius-md)",
              border: "1px solid var(--color-slate-300)",
              fontSize: "0.95rem",
              backgroundColor: "var(--color-white)",
            }}
          />
        </div>

        {/* Message */}
        <div>
          <label
            htmlFor="form-message"
            style={{ display: "block", fontSize: "0.875rem", fontWeight: 600, color: "var(--color-slate-800)", marginBottom: "0.375rem" }}
          >
            How can we help? <span style={{ color: "#DC2626" }}>*</span>
          </label>
          <textarea
            id="form-message"
            required
            rows={5}
            placeholder="Tell us what you need: a robotics or STEM lab for your school, a workshop, a development project, a collaboration, or anything else."
            value={formData.message}
            onChange={(e) => setFormData({ ...formData, message: e.target.value })}
            style={{
              width: "100%",
              padding: "0.75rem 1rem",
              borderRadius: "var(--radius-md)",
              border: "1px solid var(--color-slate-300)",
              fontSize: "0.95rem",
              backgroundColor: "var(--color-white)",
              fontFamily: "inherit",
              resize: "vertical",
            }}
          />
        </div>

        {/* Privacy Checkbox */}
        <div style={{ display: "flex", gap: "0.625rem", alignItems: "flex-start" }}>
          <input
            id="form-privacy"
            type="checkbox"
            required
            checked={formData.privacyConsent}
            onChange={(e) => setFormData({ ...formData, privacyConsent: e.target.checked })}
            style={{ marginTop: "0.25rem", width: "16px", height: "16px", cursor: "pointer" }}
          />
          <label htmlFor="form-privacy" style={{ fontSize: "0.825rem", color: "var(--color-slate-600)", lineHeight: 1.4 }}>
            I acknowledge that my submitted details will be processed to respond to this enquiry in accordance with Alistron&apos;s Privacy Notice. Data will not be shared with third parties.
          </label>
        </div>

        {/* Submit Button */}
        <button
          type="submit"
          disabled={status === "submitting"}
          className="btn btn-brand btn-lg"
          style={{ width: "100%", marginTop: "0.5rem" }}
        >
          {status === "submitting" ? (
            <>
              <Loader2 size={18} className="animate-spin" /> Sending…
            </>
          ) : (
            <>
              <Send size={18} /> Send Enquiry
            </>
          )}
        </button>
      </form>
    </div>
  );
}
