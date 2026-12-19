import { deletePushSubscription, fetchPushState, savePushSubscription } from '@/api/push'

import { clientFor } from './client'

/**
 * Push in the browser (ADR 0053). iPhone only supports it for an app that is on the home screen ("Zet op beginscherm"),
 * so `pushSupport` tells the screen which case it is in.
 */
export type PushSupport = 'ready' | 'needs-home-screen' | 'unsupported'

export function pushSupport(): PushSupport {
  const ios = /iphone|ipad|ipod/i.test(navigator.userAgent)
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

/** Whether this browser is subscribed and the server still knows it. */
export async function pushEnabled(): Promise<boolean> {
  if (Notification.permission !== 'granted') return false
  const subscription = await currentSubscription()
  if (subscription === null) return false
  return (await fetchPushState(subscription.endpoint, clientFor('push'))).subscribed
}
