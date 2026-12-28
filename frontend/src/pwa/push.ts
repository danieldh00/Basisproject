import { ApiError } from '@/api/errors'
import { deletePushSubscription, fetchPushState, savePushSubscription } from '@/api/push'

import { clientFor } from './client'
import { isIos } from './tablet'

/**
 * Push in the browser (ADR 0053). iPhone only supports it for an app that is on the home screen ("Zet op beginscherm"),
 * so `pushSupport` tells the screen which case it is in.
 */
export type PushSupport = 'ready' | 'needs-home-screen' | 'unsupported'

export function pushSupport(): PushSupport {
  const ios = isIos()
  const standalone = window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true
  if (ios && !standalone) return 'needs-home-screen'
  return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window ? 'ready' : 'unsupported'
}

export async function currentSubscription(): Promise<PushSubscription | null> {
  const registration = await navigator.serviceWorker.ready
  return registration.pushManager.getSubscription()
}

function applicationKey(publicKey: string): Uint8Array<ArrayBuffer> {
  const binary = atob(publicKey.replace(/-/g, '+').replace(/_/g, '/'))
  const bytes = new Uint8Array(new ArrayBuffer(binary.length))
  for (let index = 0; index < binary.length; index += 1) bytes[index] = binary.charCodeAt(index)
  return bytes
}

/** Asks permission, subscribes and tells the server. Returns false when the user said no. */
export async function enablePush(): Promise<boolean> {
  const client = clientFor('push')
  if ((await Notification.requestPermission()) !== 'granted') return false
  const registration = await navigator.serviceWorker.ready
  const { public_key: key } = await fetchPushState(null, client)
  const subscription = (await registration.pushManager.getSubscription()) ?? (await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: applicationKey(key) }))
  const json = subscription.toJSON()
  if (json.endpoint === undefined || json.keys?.p256dh === undefined || json.keys.auth === undefined) throw new Error('Incomplete push subscription')
  await savePushSubscription({ endpoint: json.endpoint, keys: { p256dh: json.keys.p256dh, auth: json.keys.auth } }, client)
  return true
}

export async function disablePush(): Promise<void> {
  const subscription = await currentSubscription()
  if (subscription === null) return
  await deletePushSubscription(subscription.endpoint, clientFor('push'))
  await subscription.unsubscribe()
}

/** The subscription of this browser, if it has one. Also works on the desktop screens. */
async function deviceSubscription(): Promise<PushSubscription | null> {
  if (!('serviceWorker' in navigator)) return null
  // Not `ready`: that one never answers in a browser where the phone app was never opened.
  const registration = await navigator.serviceWorker.getRegistration('/pwa/')
  return (await registration?.pushManager.getSubscription()) ?? null
}

/** For "Overal elders uitloggen" and a new password: the one subscription that stays. */
export async function devicePushEndpoint(): Promise<string | null> {
  try {
    return (await deviceSubscription())?.endpoint ?? null
  } catch {
    return null
  }
}

/**
 * After signing in: the previous person on this device may never have signed out (an expired session), so their messages
 * would keep coming in. The server knows whose subscription it is. Never stops the sign-in.
 */
export async function endPushOfOthers(): Promise<void> {
  try {
    const subscription = await deviceSubscription()
    if (subscription === null || (await isMine(subscription.endpoint))) return
    await subscription.unsubscribe()
  } catch {
    // No answer: the screen "Meer" still shows that push is off for this person.
  }
}

async function isMine(endpoint: string): Promise<boolean> {
  try {
    return (await fetchPushState(endpoint, clientFor(null))).subscribed
  } catch (error) {
    // Someone without the push part never has a subscription.
    if (error instanceof ApiError && error.status === 403) return false
    throw error
  }
}

/**
 * Before sign-out: this device no longer gets the notifications of the person who leaves. Never stops the sign-out: a
 * browser without push, without a service worker or without connection simply has nothing to end.
 */
export async function endPushOnSignOut(): Promise<void> {
  try {
    const subscription = await deviceSubscription()
    if (subscription === null) return
    // First on the device itself: that also works when the server cannot be reached.
    await subscription.unsubscribe()
    await deletePushSubscription(subscription.endpoint, clientFor(null))
  } catch {
    // The server removes a subscription that no longer exists at the first push it cannot deliver.
  }
}

/** Whether this browser is subscribed and the server still knows it. */
export async function pushEnabled(): Promise<boolean> {
  if (Notification.permission !== 'granted') return false
  const subscription = await currentSubscription()
  if (subscription === null) return false
  return (await fetchPushState(subscription.endpoint, clientFor('push'))).subscribed
}
