import React from 'react';
import { motion, useSpring } from 'framer-motion';
import { useCursorFollower } from '../../hooks/useCursorFollower';

const SPRING_CONFIG = { damping: 28, stiffness: 320, mass: 0.45 };

const CursorFollower = () => {
  const { x, y, isHovering, enabled } = useCursorFollower();
  const smoothX = useSpring(x, SPRING_CONFIG);
  const smoothY = useSpring(y, SPRING_CONFIG);

  if (!enabled) return null;

  return (
    <motion.div
      aria-hidden="true"
      className="fixed top-0 left-0 w-6 h-6 border-2 border-gold rounded-full pointer-events-none z-[9999] hidden md:block will-change-transform"
      style={{
        x: smoothX,
        y: smoothY,
      }}
      animate={{
        scale: isHovering ? 2.2 : 1,
        backgroundColor: isHovering ? 'rgba(201, 165, 90, 0.2)' : 'rgba(201, 165, 90, 0)',
      }}
      transition={{ duration: 0.18 }}
    />
  );
};

export default CursorFollower;
