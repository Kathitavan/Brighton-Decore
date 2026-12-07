import { useEffect, useRef, useState } from 'react';

/**
 * Tracks whether a heavy container (3D Canvas / Video) is near the viewport
 * and the browser tab is active, pausing GPU/animation loops when offscreen.
 */
export function useViewportVisibility({ rootMargin = '250px 0px', threshold = 0.01 } = {}) {
  const ref = useRef(null);
  const [inView, setInView] = useState(true);
  const [tabVisible, setTabVisible] = useState(() =>
    typeof document !== 'undefined' ? !document.hidden : true
  );

  useEffect(() => {
    const onVisibility = () => setTabVisible(!document.hidden);
    document.addEventListener('visibilitychange', onVisibility);
    return () => document.removeEventListener('visibilitychange', onVisibility);
  }, []);

  useEffect(() => {
    const el = ref.current;
    if (!el || typeof window === 'undefined' || !window.IntersectionObserver) {
      return undefined;
    }

    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          setInView(entry.isIntersecting);
        });
      },
      { rootMargin, threshold }
    );

    observer.observe(el);
    return () => observer.disconnect();
  }, [rootMargin, threshold]);

  return { ref, inView, tabVisible, isActive: inView && tabVisible };
}
