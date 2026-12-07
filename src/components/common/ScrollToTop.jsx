import { useEffect } from 'react';
import { useLocation } from 'react-router-dom';

const ScrollToTop = () => {
  const { pathname, hash } = useLocation();

  useEffect(() => {
    // Allow explicit anchor targets (e.g. /contact#contact-form, /services#flooring)
    // to scroll cleanly to their destination section rather than snapping back to top.
    if (hash) {
      return;
    }
    if (window.__brightonLenis && typeof window.__brightonLenis.scrollTo === 'function') {
      window.__brightonLenis.scrollTo(0, { immediate: true });
    }
    window.scrollTo({ top: 0, left: 0, behavior: 'auto' });
  }, [pathname, hash]);

  return null;
};

export default ScrollToTop;
