import { usePage } from "@inertiajs/react";
import { useState } from "react";

export default function TestEmail() {
    const { canTestMail } = usePage().props;
    const [sending, setSending] = useState(false);
    const [status, setStatus] = useState(
        "Sends only to the configured sender’s inbox.",
    );
    if (!canTestMail) return null;

    async function send() {
        setSending(true);
        setStatus("Sending test email…");
        try {
            const token = document.cookie
                .split(/;\s*/)
                .find((cookie) => cookie.startsWith("XSRF-TOKEN="))
                ?.slice("XSRF-TOKEN=".length);
            if (!token) {
                setStatus(
                    "Your session expired. Reload the page to send a test.",
                );
                return;
            }
            const response = await fetch("/desk/settings/test-email", {
                method: "POST",
                headers: {
                    Accept: "application/json",
                    "X-XSRF-TOKEN": decodeURIComponent(token),
                },
            });
            if (response.status === 429) {
                setStatus("Too many tests. Please wait before trying again.");
            } else if (response.status === 419 || response.status === 401) {
                setStatus(
                    "Your session expired. Reload the page to send a test.",
                );
            } else if (response.ok && (await response.json()).sent === true) {
                setStatus("Gmail accepted the test. Check the sender’s inbox.");
            } else {
                setStatus(
                    "Could not send the test. Check the email configuration.",
                );
            }
        } catch {
            setStatus(
                "Could not confirm the send. Check the sender’s inbox before trying again.",
            );
        } finally {
            setSending(false);
        }
    }

    return (
        <div className="row">
            <button
                type="button"
                className="btn secondary sm"
                disabled={sending}
                onClick={send}
                aria-describedby="mail-test-status"
            >
                Send test email
            </button>
            <small role="status" id="mail-test-status">
                {status}
            </small>
        </div>
    );
}
