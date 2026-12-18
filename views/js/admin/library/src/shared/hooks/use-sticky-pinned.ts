import { useCallback, useRef, useState } from "react"

/**
 * Tells whether a `position: sticky; bottom: -1px` element is currently stuck to the viewport:
 * while stuck it is cut by exactly one pixel, so it is never fully visible.
 */
export function useStickyPinned<T extends HTMLElement>(): [(node: T | null) => void, boolean] {
  const [pinned, setPinned] = useState(false)
  const observer = useRef<IntersectionObserver | null>(null)

  const ref = useCallback((node: T | null) => {
    observer.current?.disconnect()
    if (!node) return
    observer.current = new IntersectionObserver(([entry]) => setPinned(entry.intersectionRatio < 1), { threshold: [1] })
    observer.current.observe(node)
  }, [])

  return [ref, pinned]
}
