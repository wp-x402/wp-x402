/**
 * Keeps Tools → x402 Payments up to date while it's open, and rings a cash register if it's asked to.
 *
 * WordPress' heartbeat asks the site what came in since the newest payment on the page (Payments\Live). When something
 * did, the page is fetched again and its data-wp-x402-live elements are replaced, so PHP stays the only place that
 * writes them.
 */
(() => {
  'use strict'

  // The names PHP and this script share (Payments\Live).
  const { wp, wpX402Payments: shared } = window
  const live = document.getElementById('wp-x402-live')
  if (!live || !shared || !wp || !wp.heartbeat || !wp.hooks) {
    return
  }

  const INTERVAL_SECONDS = 15
  const STORAGE_ON = 'wpX402PaymentsLive'
  const STORAGE_SOUND = 'wpX402PaymentsSound'
  const SCROLL = '.wp-x402-scroll'

  const hint = document.getElementById('wp-x402-live-hint')
  const on = document.getElementById('wp-x402-live-on')
  const sound = document.getElementById('wp-x402-live-sound')
  const status = document.getElementById('wp-x402-live-status')
  let audio = null
  let busy = false
  let latest = Number(live.dataset.latest)

  /** Read a choice kept in this browser. Storage can be off, which throws. */
  const recall = (key, fallback) => {
    try {
      const value = window.localStorage.getItem(key)
      return value === null ? fallback : value === '1'
    } catch {
      return fallback
    }
  }

  /** Keep a choice in this browser: a sound suits the computer it's on, not the person everywhere. */
  const remember = (key, value) => {
    try {
      window.localStorage.setItem(key, value ? '1' : '0')
    } catch {
      // The choice lasts until the page is closed.
    }
  }

  /**
   * Play a cash register: the drawer's two clicks, then its bell, in under a second.
   * Made here, so there's no sound file to load or license.
   * @param {BaseAudioContext} context
   */
  const ring = (context) => {
    const start = context.currentTime + 0.02
    const out = context.createGain()
    out.gain.value = 0.25
    out.connect(context.destination)

    // Each click is a burst of noise that fades within itself.
    const noise = context.createBuffer(1, Math.ceil(context.sampleRate * 0.05), context.sampleRate)
    const samples = noise.getChannelData(0)
    for (let i = 0; i < samples.length; i++) {
      samples[i] = (Math.random() * 2 - 1) * (1 - i / samples.length) ** 3
    }
    for (const at of [0, 0.09]) {
      const click = context.createBufferSource()
      const filter = context.createBiquadFilter()
      click.buffer = noise
      filter.type = 'bandpass'
      filter.frequency.value = 2400
      click.connect(filter).connect(out)
      click.start(start + at)
    }

    // A bell's partials aren't whole multiples of its note, and the higher ones fade sooner.
    for (const [ratio, volume, seconds] of [[1, 0.5, 0.7], [2.76, 0.25, 0.4], [5.4, 0.12, 0.2]]) {
      const partial = context.createOscillator()
      const envelope = context.createGain()
      const at = start + 0.17
      partial.frequency.value = 2093 * ratio
      envelope.gain.setValueAtTime(0, at)
      envelope.gain.linearRampToValueAtTime(volume, at + 0.004)
      envelope.gain.exponentialRampToValueAtTime(0.0001, at + seconds)
      partial.connect(envelope).connect(out)
      partial.start(at)
      partial.stop(at + seconds)
    }
  }

  /** Browsers keep a page silent until it's clicked or typed in. Say so while that's the case. */
  const showHint = () => {
    hint.hidden = !(on.checked && sound.checked && audio && audio.state !== 'running')
  }

  /** Get the sound ready, as far as the browser lets us. */
  const prepareSound = () => {
    if (!on.checked || !sound.checked) {
      showHint()
      return
    }
    if (!audio) {
      audio = new window.AudioContext()
      audio.addEventListener('statechange', showHint)
    }
    if (audio.state !== 'running') {
      audio.resume().catch(() => {})
    }
    // Without this, the heartbeat stops after 10 minutes without a click; with it, after an hour.
    wp.heartbeat.disableSuspend()
    showHint()
  }

  /**
   * Replace an element's contents, and put the scroll position and keyboard focus back where they were.
   * @param {Element|null} current
   * @param {Element} fresh
   */
  const replace = (current, fresh) => {
    if (!current || current.innerHTML === fresh.innerHTML) {
      return
    }

    const focused = current.contains(document.activeElement) ? document.activeElement : null
    const scroll = current.querySelector(SCROLL)
    const left = scroll ? scroll.scrollLeft : 0
    current.replaceChildren(...fresh.childNodes)

    const scrolled = current.querySelector(SCROLL)
    if (scrolled) {
      scrolled.scrollLeft = left
    }
    if (focused) {
      const same = ['class', 'href', 'name']
      const match = [...current.querySelectorAll(focused.tagName)].find((element) =>
        same.every((name) => element.getAttribute(name) === focused.getAttribute(name))
      )
      const target = match || scrolled
      if (target) {
        target.focus({ preventScroll: true })
      }
    }
  }

  /**
   * Fetch this page again and show what changed.
   * @returns {Promise<boolean>} Whether it worked: a signed-out session gets the login page instead.
   */
  const refresh = async () => {
    const response = await fetch(window.location.href, { credentials: 'same-origin' })
    const page = new DOMParser().parseFromString(await response.text(), 'text/html')
    const blocks = [...page.querySelectorAll('[data-wp-x402-live]')]
    if (!response.ok || blocks.length === 0) {
      return false
    }
    blocks.forEach((fresh) =>
      replace(document.querySelector(`[data-wp-x402-live="${fresh.dataset.wpX402Live}"]`), fresh)
    )
    return true
  }

  // Ask with each heartbeat, unless updates are off.
  wp.hooks.addAction('heartbeat.send', shared.handle, (data) => {
    if (on.checked) {
      data[shared.handle] = { [shared.keyLatest]: latest, [shared.keyNetwork]: live.dataset.network }
    }
  })

  // One update, one message and one sound, however many payments came in. If the page can't be fetched, `latest` stays
  // as it was, so the next heartbeat tries again.
  wp.hooks.addAction('heartbeat.tick', shared.handle, async (response) => {
    const news = response && response[shared.handle]
    if (!news || busy || !on.checked) {
      return
    }

    busy = true
    // Emptied first, so the same words twice are still announced.
    status.textContent = ''
    if (await refresh().catch(() => false)) {
      latest = news[shared.keyLatest]
      status.textContent = news[shared.keyMessage]
      if (sound.checked && audio && audio.state === 'running') {
        ring(audio)
      }
    }
    busy = false
  })

  on.addEventListener('change', () => {
    remember(STORAGE_ON, on.checked)
    sound.disabled = !on.checked
    prepareSound()
    if (on.checked) {
      wp.heartbeat.connectNow()
    }
  })

  // Turning it on plays it once: that's what it sounds like, and the click is what lets the browser play it.
  sound.addEventListener('change', async () => {
    remember(STORAGE_SOUND, sound.checked)
    prepareSound()
    if (sound.checked) {
      await audio.resume().catch(() => {})
      ring(audio)
    }
  })

  // After a reload the browser wants another click or key before it plays anything.
  for (const event of ['click', 'keydown']) {
    document.addEventListener(event, () => {
      if (audio && audio.state !== 'running') {
        prepareSound()
      }
    })
  }

  on.checked = recall(STORAGE_ON, true)
  sound.checked = recall(STORAGE_SOUND, false)
  sound.disabled = !on.checked
  live.hidden = false
  wp.heartbeat.interval(INTERVAL_SECONDS)
  prepareSound()
})()
