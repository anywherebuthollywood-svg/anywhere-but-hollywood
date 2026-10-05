// Helpers for the DevKinsta mail catcher (Mailhog on 127.0.0.1:15400).
//
// Local delivery is not immediate: the site hands mail to the container MTA and
// Mailhog only exposes it in batches, sometimes minutes later. Assertions about
// message bodies therefore need a real time budget instead of a couple of quick
// polls. Tests that only need a working confirmation link should not touch
// Mailhog at all (see the verify-link action in tests/support/accounts.php).
const MAILHOG_MESSAGES = 'http://127.0.0.1:15400/api/v2/messages';

async function mailBodies() {
  const response = await fetch(MAILHOG_MESSAGES);
  const data = await response.json();
  return (data.items || []).map((item) => item.Content?.Body || '');
}

async function waitForMail(predicate, { attempts = 60, delayMs = 1000 } = {}) {
  for (let attempt = 0; attempt < attempts; attempt += 1) {
    const bodies = await mailBodies();
    if (bodies.some(predicate)) {
      return true;
    }
    await new Promise((resolve) => setTimeout(resolve, delayMs));
  }
  return false;
}

module.exports = { mailBodies, waitForMail };
