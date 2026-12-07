import React, { useEffect, Suspense, lazy } from 'react';
import { Routes, Route, useLocation, Navigate } from 'react-router-dom';
import { AnimatePresence } from 'framer-motion';
import Lenis from 'lenis';

// Components
import Navbar from './components/common/Navbar';
import Footer from './components/common/Footer';
import CursorFollower from './components/common/CursorFollower';
import ScrollToTop from './components/common/ScrollToTop';
import LoadingScreen from './components/common/LoadingScreen';
import CustomizeButton from './components/common/CustomizeButton';

// Route-level code-split pages (improves initial load while keeping UI identical)
import Home from './pages/Home';
const About = lazy(() => import('./pages/About'));
const Services = lazy(() => import('./pages/Services'));
const RoomViewer = lazy(() => import('./pages/RoomViewer'));
const Blog = lazy(() => import('./pages/Blog'));
const Testimonials = lazy(() => import('./pages/Testimonials'));
const Contact = lazy(() => import('./pages/Contact'));
const Products = lazy(() => import('./pages/Products'));
const NotFound = lazy(() => import('./pages/NotFound'));

function App() {
  const location = useLocation();
  const isRoomViewer = location.pathname === '/room-viewer';

  useEffect(() => {
    // Initialize Lenis smooth scroll
    const lenis = new Lenis({
      duration: 0.85,
      easing: (t) => Math.min(1, 1.001 - Math.pow(2, -10 * t)),
      orientation: 'vertical',
      gestureOrientation: 'vertical',
      smoothWheel: true,
      wheelMultiplier: 1.05,
      smoothTouch: false,
      touchMultiplier: 1.5,
      infinite: false,
      prevent: (node) => {
        return (
          node.hasAttribute('data-lenis-prevent') ||
          node.closest('[data-lenis-prevent]') !== null ||
          node.closest('.lenis-prevent') !== null ||
          node.closest('[role="dialog"]') !== null ||
          node.closest('.modal-scroll-area') !== null ||
          node.closest('.fixed') !== null ||
          document.body.classList.contains('modal-open') ||
          document.body.style.overflow === 'hidden'
        );
      },
    });

    if (isRoomViewer) {
      lenis.stop();
    } else {
      lenis.start();
    }

    function raf(time) {
      lenis.raf(time);
      requestAnimationFrame(raf);
    }

    requestAnimationFrame(raf);

    return () => {
      lenis.destroy();
    };
  }, [isRoomViewer]);

  return (
    <div className="min-h-screen w-full">
      <LoadingScreen />
      <ScrollToTop />
      <CursorFollower />
      {!isRoomViewer && <Navbar />}

      <main>
        <Suspense fallback={<div className="min-h-screen bg-[#0A0908]" aria-hidden="true" />}>
          <AnimatePresence mode="wait">
            <Routes location={location} key={location.pathname}>
              <Route path="/" element={<Home />} />
              <Route path="/portfolio" element={<Navigate to="/products" replace />} />
              <Route path="/about" element={<About />} />
              <Route path="/services" element={<Services />} />
              <Route path="/room-viewer" element={<RoomViewer />} />
              <Route path="/blog" element={<Blog />} />
              <Route path="/testimonials" element={<Testimonials />} />
              <Route path="/contact" element={<Contact />} />
              <Route path="/products" element={<Products />} />
              <Route path="*" element={<NotFound />} />
            </Routes>
          </AnimatePresence>
        </Suspense>
      </main>

      {!isRoomViewer && <CustomizeButton />}
      {!isRoomViewer && <Footer />}
    </div>
  );
}

export default App;
