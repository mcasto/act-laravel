// Client for an audition's scripts/sides and registrations, shared by the
// admin Auditions page and the director page. Both servers expose the same
// paths under different bases:
//   admin:    /api/admin/auditions/{showId}   (admin login token)
//   director: /api/director/shows/{showId}    (director-page token)
// Used by AuditionFilesCard, AuditionRegistrationsCard and RegistrantEmailDialog.
//
// Every function resolves to the useful part of the response or throws an
// Error whose message is fit to show (the server's own message when it sent
// one). `onHttpError(status, body)` lets the director page react to 401/403.

export const makeAuditionManageApi = ({ base, token, onHttpError }) => {
  const request = async (method, path, body, { raw = false } = {}) => {
    const headers = { Accept: "application/json", Authorization: `Bearer ${token()}` };
    let payload;
    if (body instanceof FormData) {
      payload = body;
    } else if (body !== undefined) {
      headers["Content-Type"] = "application/json";
      payload = JSON.stringify(body);
    }

    let response;
    try {
      response = await fetch(`${base}${path}`, { method, headers, body: payload, cache: "no-store" });
    } catch {
      throw new Error("Can't reach the server. Check your internet connection.");
    }

    if (raw && response.ok) return response;

    let json = null;
    try {
      json = await response.json();
    } catch {
      // not JSON
    }

    if (!response.ok) {
      onHttpError?.(response.status, json);
      const message =
        json?.message ||
        (response.status === 413 ? "That file is too big." : `Something went wrong (${response.status}).`);
      const error = new Error(message);
      error.status = response.status;
      error.body = json;
      throw error;
    }

    if (json?.status === "error") throw new Error(json.message);
    return json;
  };

  return {
    listFiles: () => request("GET", "/audition/files").then((r) => r.files),

    uploadFile: (file) => {
      const form = new FormData();
      form.append("file", file);
      return request("POST", "/audition/files", form).then((r) => r.files);
    },

    deleteFile: (id) => request("DELETE", `/audition/files/${id}`).then((r) => r.files),

    listRegistrations: () => request("GET", "/registrations").then((r) => r.registrations),

    deleteRegistration: (id) => request("DELETE", `/registrations/${id}`),

    /** {registration_ids, subject, body} → {sent, failed} */
    emailRegistrants: (payload) => request("POST", "/registrations/email", payload),

    /** Downloads the CSV through the browser (the request needs the token, so no plain link). */
    downloadCsv: async () => {
      const response = await request("GET", "/registrations/csv", undefined, { raw: true });
      const disposition = response.headers.get("content-disposition") || "";
      const filename = disposition.match(/filename="?([^";]+)"?/)?.[1] || "audition-registrations.csv";
      const url = URL.createObjectURL(await response.blob());
      const link = document.createElement("a");
      link.href = url;
      link.download = filename;
      document.body.appendChild(link);
      link.click();
      link.remove();
      setTimeout(() => URL.revokeObjectURL(url), 10000);
    },
  };
};

/** "1.2 MB", "340 KB" */
export const fileSize = (bytes) =>
  bytes >= 1024 * 1024 ? `${(bytes / 1024 / 1024).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;

/**
 * A wa.me link for a typed phone number, or null if it doesn't look like one.
 * Ecuadorian local numbers (099…) get the country code (593).
 */
export const whatsappLink = (phone) => {
  let digits = String(phone || "").replace(/\D/g, "");
  if (digits.length < 8) return null;
  if (digits.startsWith("0")) digits = `593${digits.slice(1)}`;
  return `https://wa.me/${digits}`;
};
