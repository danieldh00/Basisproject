# Mobile app: push notifications

Push notifications on the phone, sent with our own Web Push encryption (no third-party push service). Switched on per device under Meer; per user a switch per kind: open questions, to test, mentions, new tasks, monitors, cook timers and lists (off by default).

Where: `backend/app/Domains/Push` (`PushTopic`, `PushPreferences`, `PushNotifier`), `backend/app/Domains/Report/ReportPush.php`, `frontend/src/pwa/push.ts`, `frontend/src/pwa/components/PushTopics.vue`
ADR: 0053, 0079, 0088, 0089

Signing out ends push on that device (`endPushOnSignOut`); blocking or deleting an account ends it on all devices. "Overal elders uitloggen" and a new password end it on the other devices, and somebody else signing in ends it on that device (`endPushOfOthers`).
