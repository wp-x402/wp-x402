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
  // The recording is as loud as it can be, which is too loud for a notice.
  const VOLUME = 0.5

  const hint = document.getElementById('wp-x402-live-hint')
  const on = document.getElementById('wp-x402-live-on')
  const sound = document.getElementById('wp-x402-live-sound')
  const status = document.getElementById('wp-x402-live-status')
  let audio = null
  let busy = false
  let latest = Number(live.dataset.latest)
  let recording = null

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
   * Get the recording, once: nobody downloads it without asking for the sound.
   * @returns {Promise<AudioBuffer|null>} Null when it can't be had. The next sound tries again.
   */
  const load = () => {
    if (!recording) {
      recording = fetch(shared.sound)
        .then((response) => (response.ok ? response.arrayBuffer() : Promise.reject(new Error(response.statusText))))
        .then((data) => audio.decodeAudioData(data))
        .catch(() => {
          recording = null
          return null
        })
    }
    return recording
  }

  /** Play the cash register. The message is on the page either way. */
  const ring = async () => {
    const buffer = await load()
    if (!buffer) {
      return
    }
    const source = audio.createBufferSource()
    const volume = audio.createGain()
    source.buffer = buffer
    volume.gain.value = VOLUME
    source.connect(volume).connect(audio.destination)
    source.start()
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
    load()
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
        ring()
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
      ring()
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
