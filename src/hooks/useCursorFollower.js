import { useEffect, useState } from 'react';
import { useMotionValue } from 'framer-motion';

export const useCursorFollower = () => {
  const x = useMotionValue(-100);
  const y = useMotionValue(-100);
  const [isHovering, setIsHovering] = useState(false);
  const [enabled, setEnabled] = useState(false);

  useEffect(() => {
    const finePointer = window.matchMedia?.('(pointer: fine)')?.matches;
    const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
    if (!finePointer || reducedMotion) {
      return undefined;
    }

    const onMouseMove = (e) => {
      if (!enabled) setEnabled(true);
      x.set(e.clientX - 12);
      y.set(e.clientY - 12);
    };

    const onMouseOver = (e) => {
      const target = e.target;
      const hoveringInteractive =
        target?.tagName === 'A' ||
        target?.tagName === 'BUTTON' ||
        Boolean(target?.closest?.('button, a'));
      setIsHovering((prev) => (prev === hoveringInteractive ? prev : hoveringInteractive));
    };

    window.addEventListener('mousemove', onMouseMove, { passive: true });
    window.addEventListener('mouseover', onMouseOver, { passive: true });

    return () => {
      window.removeEventListener('mousemove', onMouseMove);
      window.removeEventListener('mouseover', onMouseOver);
    };
  }, [enabled, x, y]);

  return { x, y, isHovering, enabled };
};
