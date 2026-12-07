import React, { useState, useRef, useEffect, useMemo } from 'react';
import { useLocation } from 'react-router-dom';
import { motion, AnimatePresence, useInView } from 'framer-motion';
import { Phone, Mail, Clock, ChevronDown, Ruler, CheckCircle2, ShieldCheck, AlertCircle, Loader2, Send, Calendar, MessageSquare } from 'lucide-react';
import PageTransition from '../components/common/PageTransition';
import SEO from '../components/common/SEO';
import WorldGlobe from '../components/contact/WorldGlobe';
import ModernMap from '../components/contact/ModernMap';
import InnovativeAddressBlock from '../components/common/InnovativeAddressBlock';
import { company, faqItems } from '../config/company';
import { BLIND_PRODUCTS } from '../data/roomProducts';
import { fetchCsrfToken, submitLead } from '../services/leadService';
import styles from '../styles/pages/contact.module.css';

const TIME_WINDOWS = [
  'Morning (9:00 AM - 12:00 PM)',
  'Afternoon (12:00 PM - 3:00 PM)',
  'Late Afternoon (3:00 PM - 5:00 PM)',
  'Flexible / Any Time',
];

function mapCategoryToServiceOption(category) {
  const c = (category || '').toLowerCase();
  if (c.includes('blind')) return 'Window Blinds (Roller, Zebra, Honeycomb)';
  if (c.includes('drapery') || c.includes('curtain') || c.includes('covering')) return 'Custom Drapery & Curtains';
  if (c.includes('motor')) return 'Smart Motorized Shading & Automation';
  if (c.includes('floor')) return 'Luxury Flooring';
  return 'Free Site Measurement & Consultation';
}

function decodeRoomLookFromParams(params) {
  if (!params.has('blind') && !params.has('curtain') && !params.has('floor') && !params.has('wall') && !params.has('light')) {
    return null;
  }
  return {
    blindType: params.get('blind') || 'none',
    blindOpen: params.has('bOpen') ? parseFloat(params.get('bOpen')) : 0.2,
    curtainColor: params.get('curtain') || 'none',
    curtainOpen: params.has('cOpen') ? parseFloat(params.get('cOpen')) : 0.65,
    floorType: params.get('floor') || 'lightoak',
    wallColor: params.has('wall') ? `#${params.get('wall').replace(/^#/, '')}` : '#F5F0E8',
    sofaColor: params.has('sofa') ? `#${params.get('sofa').replace(/^#/, '')}` : '#ECE7DE',
    sofaStyle: params.get('sofaStyle') || 'modern',
    rugColor: params.get('rug') ? (params.get('rug') === 'none' ? 'none' : `#${params.get('rug').replace(/^#/, '')}`) : '#D8D4CC',
    rugPattern: params.get('rugPat') || 'solid',
    lightMode: params.get('light') || 'bright',
  };
}

function formatRoomLookSummary(roomLook, configUrl) {
  if (!roomLook) return '';
  const blindObj = BLIND_PRODUCTS.find((b) => b.id === roomLook.blindType);
  const blindLabel = roomLook.blindType && roomLook.blindType !== 'none'
    ? `${blindObj?.name || roomLook.blindType} (${Math.round((roomLook.blindOpen ?? 0.2) * 100)}% Open${blindObj?.materialBadge ? `, ${blindObj.materialBadge}` : ''})`
    : 'None (Bare Window)';
  const curtainLabel = roomLook.curtainColor && roomLook.curtainColor !== 'none'
    ? `${roomLook.curtainColor} (${Math.round((roomLook.curtainOpen ?? 0.65) * 100)}% Parted)`
    : 'None';

  const lines = [
    '3D Room Studio Specifications:',
    `• Window Blinds: ${blindLabel}`,
    `• Drapery / Curtains: ${curtainLabel}`,
    `• Room Flooring: ${roomLook.floorType || 'lightoak'}`,
    `• Wall Tone: ${roomLook.wallColor || '#F5F0E8'}`,
    `• Seating: ${roomLook.sofaStyle || 'modern'} (${roomLook.sofaColor || '#ECE7DE'})`,
    `• Lighting Ambiance: ${roomLook.lightMode || 'bright'}`,
  ];
  if (configUrl) {
    lines.push(`• 3D Look Reference: ${configUrl}`);
  }
  return lines.join('\n');
}

function buildQuoteMessage({ productName, productId, category, finish, material, variant, productDesc }) {
  const parts = [`Price quote inquiry for ${productName || 'Custom Product'}.`];
  if (finish) parts.push(`Selected finish: ${finish}.`);
  if (material) parts.push(`Material/Fabric: ${material}.`);
  if (variant) parts.push(`Specification: ${variant}.`);
  if (category) parts.push(`Category: ${category}.`);
  if (productId) parts.push(`Product ID: ${productId}.`);
  if (productDesc) parts.push(`Details: ${productDesc}`);
  return parts.join(' ');
}

function getLocalTodayIso() {
  const now = new Date();
  const y = now.getFullYear();
  const m = String(now.getMonth() + 1).padStart(2, '0');
  const d = String(now.getDate()).padStart(2, '0');
  return `${y}-${m}-${d}`;
}

const Contact = () => {
  const location = useLocation();
  const todayIso = useMemo(() => getLocalTodayIso(), []);

  const [formState, setFormState] = useState(() => {
    let draft = {};
    try {
      draft = JSON.parse(sessionStorage.getItem('brighton_contact_draft') || '{}') || {};
    } catch {
      draft = {};
    }
    return {
      name: draft.name || '',
      email: draft.email || '',
      phone: draft.phone || '',
      service: '',
      subject: '',
      message: '',
      website: '', // Honeypot field
      preferredDate: '',
      preferredTime: '',
      propertyAddress: draft.propertyAddress || '',
    };
  });

  useEffect(() => {
    try {
      sessionStorage.setItem(
        'brighton_contact_draft',
        JSON.stringify({
          name: formState.name,
          email: formState.email,
          phone: formState.phone,
          propertyAddress: formState.propertyAddress,
        })
      );
    } catch {
      // Ignore storage restrictions
    }
  }, [formState.name, formState.email, formState.phone, formState.propertyAddress]);

  const [leadType, setLeadType] = useState('measurement');
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState(null);
  const [fieldErrors, setFieldErrors] = useState({});
  const [submitted, setSubmitted] = useState(false);
  const [submissionMeta, setSubmissionMeta] = useState(null);
  const [referenceId, setReferenceId] = useState('');
  const [expandedFaq, setExpandedFaq] = useState(null);
  const [contextBadge, setContextBadge] = useState(null);
  const [activeProductMeta, setActiveProductMeta] = useState({ productName: '', productId: '' });
  const [activeRoomLook, setActiveRoomLook] = useState(null);
  const [activeScreenshot, setActiveScreenshot] = useState(null);
  const formRef = useRef(null);
  const formCardRef = useRef(null);
  const isInView = useInView(formRef, { once: true, margin: '-50px' });

  const isAppointmentMode = leadType === 'measurement' || leadType === 'consultation';

  // Pre-warm CSRF session token on page mount
  useEffect(() => {
    fetchCsrfToken().catch(() => {
      // Token will be fetched again on submit if backend is reachable
    });
  }, []);

  // Reliable auto-scroll to #contact-form after route render & Framer Motion transition
  useEffect(() => {
    const params = new URLSearchParams(location.search);
    const hasIntent =
      location.hash === '#contact-form' ||
      Boolean(location.state?.type) ||
      Boolean(location.state?.roomLook) ||
      params.has('type') ||
      params.has('productId');

    if (!hasIntent) return;

    let cancelled = false;
    let attempts = 0;
    const timers = [];

    const scrollToForm = (smooth = true) => {
      if (cancelled) return false;
      const target = formCardRef.current || document.getElementById('contact-form');
      if (!target) return false;

      const rect = target.getBoundingClientRect();
      const targetTop = Math.max(0, rect.top + window.scrollY - 104);
      const reducedMotion = window.matchMedia?.('(prefers-reduced-motion: reduce)')?.matches;
      const lenis = window.__brightonLenis;

      if (lenis && typeof lenis.scrollTo === 'function') {
        lenis.scrollTo(targetTop, {
          duration: !smooth || reducedMotion ? 0 : 0.75,
          immediate: !smooth || reducedMotion,
        });
      }
      if (!lenis || !smooth || reducedMotion) {
        window.scrollTo({
          top: targetTop,
          left: 0,
          behavior: !smooth || reducedMotion ? 'auto' : 'smooth',
        });
      }
      return true;
    };

    const ensureLanded = () => {
      if (cancelled) return;
      const target = formCardRef.current || document.getElementById('contact-form');
      if (!target) return;
      const rect = target.getBoundingClientRect();
      // Re-align immediately if layout shift or transition interrupted initial smooth scroll
      if (rect.top > 180 || rect.top < 20) {
        scrollToForm(false);
      }
    };

    const tryScroll = () => {
      if (cancelled) return;
      if (scrollToForm(true)) {
        timers.push(setTimeout(ensureLanded, 650));
        timers.push(setTimeout(ensureLanded, 1150));
        return;
      }
      if (attempts < 15) {
        attempts += 1;
        timers.push(setTimeout(() => requestAnimationFrame(tryScroll), 60));
      }
    };

    timers.push(setTimeout(() => requestAnimationFrame(tryScroll), 120));
    return () => {
      cancelled = true;
      timers.forEach((id) => clearTimeout(id));
    };
  }, [location.key, location.hash, location.search, location.state]);

  // Handle incoming route handshakes (state + URL query params) while preventing stale prefill
  useEffect(() => {
    const state = location.state || {};
    const params = new URLSearchParams(location.search);

    const urlType = params.get('type');
    const urlSource = params.get('source');
    const determinedType =
      state.type ||
      urlType ||
      (state.roomLook || urlSource === '3d_studio' ? '3d_studio' : 'measurement');

    const source = state.source || urlSource || '';
    const decodedUrlRoom = decodeRoomLookFromParams(params);
    const resolvedRoomLook = state.roomLook || (decodedUrlRoom ? { ...decodedUrlRoom, configUrl: window.location.href.split('#')[0] } : null);
    if (resolvedRoomLook && state.configUrl && !resolvedRoomLook.configUrl) {
      resolvedRoomLook.configUrl = state.configUrl;
    }

    setLeadType(determinedType);
    setSubmitted(false);
    setError(null);
    setFieldErrors({});
    setActiveRoomLook(resolvedRoomLook);
    setActiveScreenshot(state.screenshotBase64 || null);

    if (determinedType === 'quote') {
      const pid = state.productId || params.get('productId') || '';
      const catalogMatch = BLIND_PRODUCTS.find((b) => b.id === pid);
      const productName = state.productName || params.get('productName') || catalogMatch?.name || 'Custom Product';
      const category = state.category || params.get('category') || (catalogMatch ? 'Blinds' : '');
      const finish = state.finish ?? params.get('finish') ?? '';
      const material = state.material || params.get('material') || catalogMatch?.materialBadge || '';
      const variant = state.variant || params.get('variant') || catalogMatch?.lightControl || '';
      const productDesc = state.productDesc || catalogMatch?.shortDesc || '';

      setActiveProductMeta({ productName, productId: pid });
      setContextBadge({
        label: 'Selected Product Quote',
        summary: [productName, finish && `Finish: ${finish}`, material && `Material: ${material}`].filter(Boolean).join(' · '),
      });

      setFormState((prev) => ({
        ...prev,
        service: mapCategoryToServiceOption(category),
        subject: `Price Quote Request: ${productName}`,
        message: state.message || buildQuoteMessage({ productName, productId: pid, category, finish, material, variant, productDesc }),
      }));
    } else if (determinedType === '3d_studio' && resolvedRoomLook) {
      setActiveProductMeta({ productName: '', productId: '' });
      setContextBadge({
        label: '3D Room Studio Design',
        summary: `Blinds: ${resolvedRoomLook.blindType || 'none'} · Floor: ${resolvedRoomLook.floorType || 'lightoak'} · Lighting: ${resolvedRoomLook.lightMode || 'bright'}`,
      });
      setFormState((prev) => ({
        ...prev,
        service: 'Window Blinds & Custom Room Look',
        subject: '3D Room Studio Design Consultation',
        message: `${formatRoomLookSummary(resolvedRoomLook, state.configUrl || resolvedRoomLook.configUrl)}\nLooking for an in-home measurement and detailed quote.`,
      }));
    } else if (determinedType === 'measurement' || determinedType === 'consultation') {
      setActiveProductMeta({ productName: '', productId: '' });
      const targetService = source === '3d_studio'
        ? 'Free In-Home Measurement'
        : (state.serviceName || 'Free Site Measurement & Consultation');

      if (resolvedRoomLook) {
        setContextBadge({
          label: '3D Room Studio Appointment',
          summary: `Blinds: ${resolvedRoomLook.blindType || 'none'} · Floor: ${resolvedRoomLook.floorType || 'lightoak'} · Service: ${targetService}`,
        });
      } else if (state.projectName) {
        setContextBadge({
          label: 'Portfolio Reference',
          summary: state.projectName,
        });
      } else {
        setContextBadge(null);
      }

      setFormState((prev) => ({
        ...prev,
        service: targetService,
        subject: targetService,
        message: state.message || (resolvedRoomLook
          ? `${formatRoomLookSummary(resolvedRoomLook, state.configUrl || resolvedRoomLook.configUrl)}\nRequesting a Free In-Home Measurement based on this 3D Room Studio design.`
          : (state.navToken || state.serviceName || state.projectName ? '' : prev.message)),
      }));
    } else if (determinedType === 'team') {
      setActiveProductMeta({ productName: '', productId: '' });
      setContextBadge(null);
      setFormState((prev) => ({
        ...prev,
        service: 'Design Consultation',
        subject: 'Custom Fabrication Inquiry — Design Team',
        message: state.message || 'Inquiry from website: Talk to Our Team about custom fabrications.',
      }));
    } else {
      setActiveProductMeta({ productName: '', productId: '' });
      setContextBadge(null);
    }
  }, [location.key, location.state, location.search]);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormState((prev) => ({ ...prev, [name]: value }));
    if (fieldErrors[name]) {
      setFieldErrors((prev) => {
        const next = { ...prev };
        delete next[name];
        return next;
      });
    }
  };

  const handleModeSwitch = (targetMode) => {
    setLeadType(targetMode);
    setError(null);
    setFieldErrors({});
  };

  const validateClientSide = () => {
    const errs = {};
    const nameTrim = formState.name.trim();
    const emailTrim = formState.email.trim();
    const phoneTrim = formState.phone.trim();

    if (nameTrim.length < 2 || nameTrim.length > 100) {
      errs.name = 'Please enter your full name (2–100 characters).';
    }

    const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    if (!emailRegex.test(emailTrim)) {
      errs.email = 'Please enter a valid email address.';
    }

    if (isAppointmentMode) {
      const phoneDigits = phoneTrim.replace(/\D/g, '');
      if (phoneDigits.length < 7 || phoneDigits.length > 15) {
        errs.phone = 'Please enter a valid phone number so we can confirm your appointment.';
      }
      if (!formState.preferredDate) {
        errs.preferredDate = 'Please select your preferred appointment date.';
      } else if (formState.preferredDate < todayIso) {
        errs.preferredDate = 'Appointment date cannot be in the past.';
      }
      if (!formState.preferredTime) {
        errs.preferredTime = 'Please select a preferred time window.';
      }
    } else {
      if (phoneTrim) {
        const phoneDigits = phoneTrim.replace(/\D/g, '');
        if (phoneDigits.length < 7 || phoneDigits.length > 15) {
          errs.phone = 'Please enter a valid phone number (7–15 digits) or leave blank.';
        }
      }
      if (formState.subject.trim().length < 3) {
        errs.subject = 'Please enter a subject (at least 3 characters).';
      }
      if (formState.message.trim().length < 10) {
        errs.message = 'Please enter a message of at least 10 characters.';
      }
    }

    return errs;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (loading) return;

    setError(null);
    const clientErrors = validateClientSide();
    if (Object.keys(clientErrors).length > 0) {
      setFieldErrors(clientErrors);
      setError(Object.values(clientErrors)[0]);
      return;
    }

    setFieldErrors({});
    setLoading(true);

    try {
      const payload = {
        type: leadType,
        name: formState.name.trim(),
        email: formState.email.trim(),
        phone: formState.phone.trim(),
        service: formState.service,
        subject: formState.subject.trim(),
        message: formState.message.trim(),
        website: formState.website, // Honeypot (silent drop if filled)
      };

      if (activeRoomLook) {
        payload.roomLook = activeRoomLook;
        if (activeScreenshot) {
          payload.screenshotBase64 = activeScreenshot;
        }
      }

      if (isAppointmentMode) {
        payload.serviceName = formState.service || location.state?.serviceName || 'Free In-Home Measurement';
        payload.preferredDate = formState.preferredDate;
        payload.preferredTime = formState.preferredTime;
        payload.propertyAddress = formState.propertyAddress.trim();
      } else if (leadType === 'quote') {
        payload.productName = activeProductMeta.productName || location.state?.productName;
        payload.productId = activeProductMeta.productId || location.state?.productId;
      }

      const res = await submitLead(payload);
      setReferenceId(res.referenceId);
      setSubmissionMeta({
        isAppointment: isAppointmentMode,
        emailDispatched: Boolean(res.emailDispatched),
        preferredDate: formState.preferredDate,
        preferredTime: formState.preferredTime,
        service: payload.serviceName || formState.service || formState.subject,
        email: formState.email.trim(),
      });
      setSubmitted(true);
    } catch (err) {
      console.error('[Lead Submission Error]:', err);
      if (err.fieldErrors && typeof err.fieldErrors === 'object') {
        setFieldErrors(err.fieldErrors);
      }
      setError(err.message || `Unable to submit your request. Please call us directly at ${company.phone}.`);
    } finally {
      setLoading(false);
    }
  };

  return (
    <PageTransition>
      <SEO
        title="Book a Free Site Measurement & Consultation"
        description={`Schedule your complimentary zero-cost, no-obligation window measurement and custom window decor consultation with ${company.name} in Saskatoon, SK. Call ${company.phone}.`}
      />
      <div className={styles.contactPage}>
        
        {/* Ambient Radial Emerald Mesh Orbs */}
        <div className={styles.ambientOrbTop} aria-hidden="true" />
        <div className={styles.ambientOrbBottom} aria-hidden="true" />

        {/* 1. Asymmetric Editorial Hero Section */}
        <section className="relative pt-36 pb-12 px-6 md:px-12 z-10">
          <div className="max-w-7xl mx-auto">
            <motion.div
              initial={{ opacity: 0, y: 30 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.8, ease: [0.16, 1, 0.3, 1] }}
              className="flex flex-col lg:flex-row lg:items-end justify-between gap-8"
            >
              <div className="max-w-2xl">
                <div className="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full bg-[#52B788]/18 border border-[#52B788]/40 mb-6">
                  <span className="w-2.5 h-2.5 rounded-full bg-[#52B788] animate-pulse" />
                  <span className="text-[10px] uppercase font-bold tracking-[0.25em] text-[#52B788] font-sans">
                    Saskatoon Concierge & Site Measurement
                  </span>
                </div>

                <h1
                  className="font-serif text-white leading-[1.08] mb-6 tracking-tight drop-shadow-lg"
                  style={{ fontSize: 'clamp(2.75rem, 5.5vw, 5rem)' }}
                >
                  Let's Start Your<br />
                  <span className="italic text-[#52B788]">Home Transformation.</span>
                </h1>

                <p className="text-white/80 text-lg md:text-xl font-sans font-light leading-relaxed max-w-xl drop-shadow-md">
                  Reach out to book a complimentary in-home site measurement or visit our 
                  flagship office in Saskatoon. We provide personal, tailored service across Canada.
                </p>
              </div>

              {/* Saskatoon Local Time & Availability Badge */}
              <div className="flex flex-col sm:flex-row lg:flex-col gap-3 p-5 rounded-2xl bg-[#0A120E]/90 border border-[#52B788]/30 backdrop-blur-xl max-w-sm">
                <div className="flex items-center gap-3">
                  <div className="w-3 h-3 rounded-full bg-[#52B788] animate-ping" />
                  <span className="text-xs font-sans text-white font-bold">Concierge Team Available</span>
                </div>
                <div className="text-[11px] font-mono text-[#52B788]">
                  Saskatoon, SK · CST Time Zone
                </div>
                <div className="text-[10px] uppercase tracking-wider text-white/50 font-sans border-t border-white/10 pt-2 mt-1">
                  1 Business Day Response Guaranteed
                </div>
              </div>
            </motion.div>
          </div>
        </section>

        {/* 2. Section 1 (Asymmetric Split: 3D Earth Globe & Contact Desk Cards) */}
        <section className="px-6 md:px-12 py-12 relative z-10">
          <div className="max-w-7xl mx-auto">
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
              
              {/* Left 7 Columns: Photorealistic 3D Earth Globe */}
              <motion.div
                initial={{ opacity: 0, x: -30 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.8, delay: 0.15 }}
                className="lg:col-span-7"
              >
                <WorldGlobe />
              </motion.div>

              {/* Right 5 Columns: Interactive Contact Desk Cards */}
              <motion.div
                initial={{ opacity: 0, x: 30 }}
                animate={{ opacity: 1, x: 0 }}
                transition={{ duration: 0.8, delay: 0.25 }}
                className="lg:col-span-5 space-y-5"
              >
                <div>
                  <span className="text-[10px] uppercase font-bold tracking-[0.25em] text-[#52B788] mb-2 block font-sans">
                    Reach Out Directly
                  </span>
                  <h2 className="font-serif text-white text-3xl font-bold mb-4">Office & Contacts</h2>
                </div>

                {/* Direct Phone */}
                <div className={styles.infoCard}>
                  <div className={styles.iconBox}>
                    <Phone size={20} />
                  </div>
                  <div>
                    <div className="text-[10px] uppercase tracking-[0.2em] text-white/60 font-sans font-semibold mb-1">
                      Phone / WhatsApp
                    </div>
                    <a
                      href={`tel:${company.phoneRaw}`}
                      className="font-serif text-white text-xl hover:text-[#52B788] transition-colors font-bold block"
                    >
                      {company.phone}
                    </a>
                    <span className="text-[11px] text-white/50 font-sans">{company.hours.weekdays} · {company.hours.time}</span>
                  </div>
                </div>

                {/* Email */}
                <div className={styles.infoCard}>
                  <div className={styles.iconBox}>
                    <Mail size={20} />
                  </div>
                  <div>
                    <div className="text-[10px] uppercase tracking-[0.2em] text-white/60 font-sans font-semibold mb-1">
                      Direct Email
                    </div>
                    <a
                      href={`mailto:${company.email}`}
                      className="font-serif text-white text-lg hover:text-[#52B788] transition-colors font-bold block"
                    >
                      {company.email}
                    </a>
                    <span className="text-[11px] text-white/50 font-sans">Fast Response Guaranteed</span>
                  </div>
                </div>

                {/* Office Address — Innovative Interactive Block */}
                <InnovativeAddressBlock
                  variant="card"
                  accentColor="#52B788"
                  className="mb-1"
                />

                {/* Hours */}
                <div className={styles.infoCard}>
                  <div className={styles.iconBox}>
                    <Clock size={20} />
                  </div>
                  <div>
                    <div className="text-[10px] uppercase tracking-[0.2em] text-white/60 font-sans font-semibold mb-1">
                      Operating Hours
                    </div>
                    <div className="font-serif text-white text-base">
                      {company.hours.weekdays}: {company.hours.time}
                    </div>
                  </div>
                </div>

              </motion.div>

            </div>
          </div>
        </section>

        {/* 3. Section 2 (Asymmetric Split: Modern Map & VIP Concierge Measurement Form) */}
        <section ref={formRef} className="px-6 md:px-12 py-16 relative z-10">
          <div className="max-w-7xl mx-auto">
            <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 items-start">
              
              {/* Left 6 Columns: Interactive Modern Map */}
              <motion.div
                initial={{ opacity: 0, y: 30 }}
                animate={isInView ? { opacity: 1, y: 0 } : {}}
                transition={{ duration: 0.8 }}
                className="lg:col-span-6"
              >
                <div className="mb-6">
                  <span className="text-[10px] uppercase font-bold tracking-[0.25em] text-[#52B788] mb-2 block font-sans">
                    Interactive Navigation
                  </span>
                  <h2 className="font-serif text-white text-3xl font-bold">Find Our Office</h2>
                </div>

                <ModernMap />
              </motion.div>

              {/* Right 6 Columns: VIP Concierge Measurement Booking & Contact Form */}
              <motion.div
                id="contact-form"
                ref={formCardRef}
                initial={{ opacity: 0, y: 30 }}
                animate={isInView ? { opacity: 1, y: 0 } : {}}
                transition={{ duration: 0.8, delay: 0.15 }}
                className="lg:col-span-6 scroll-mt-28"
              >
                {submitted ? (
                  <div className="h-full min-h-[480px] flex flex-col items-center justify-center text-center p-8 md:p-12 rounded-3xl bg-[#0E1E17]/95 border border-[#52B788]/40 backdrop-blur-2xl shadow-[0_30px_80px_rgba(0,0,0,0.85)]">
                    <div className="w-20 h-20 rounded-full bg-[#52B788]/20 border border-[#52B788] flex items-center justify-center mb-6 text-[#52B788] shadow-[0_0_30px_rgba(82,183,136,0.4)]">
                      <CheckCircle2 size={38} />
                    </div>

                    <div className="inline-flex items-center gap-2 px-5 py-2 rounded-full bg-[#52B788]/20 border border-[#52B788] mb-4">
                      <span className="text-xs uppercase font-mono tracking-[0.2em] text-[#52B788] font-bold">
                        REFERENCE: {referenceId}
                      </span>
                    </div>

                    {submissionMeta?.isAppointment && (
                      <div className="inline-flex items-center gap-2 px-3.5 py-1 rounded-full bg-amber-500/15 border border-amber-400/40 text-amber-300 text-[11px] font-sans font-semibold mb-4">
                        Status: Pending Confirmation
                      </div>
                    )}

                    <h3 className="font-serif text-white text-3xl font-bold mb-3">
                      {submissionMeta?.isAppointment ? 'Appointment Request Received' : 'Enquiry Received'}
                    </h3>

                    <p className="text-white/80 text-base font-sans font-light max-w-md mx-auto leading-relaxed mb-4">
                      {submissionMeta?.isAppointment
                        ? 'Thank you for choosing Brighton Decor Ltd. Your appointment request has been saved, and our team will contact you to confirm your appointment slot.'
                        : 'Thank you for contacting Brighton Decor Ltd. Your message has been received and our team will reply within 1 business day.'}
                    </p>

                    {submissionMeta?.isAppointment && (
                      <div className="w-full max-w-md bg-white/[0.04] border border-white/10 rounded-xl p-4 text-left text-xs font-sans text-white/80 space-y-1.5 mb-5">
                        <div><strong className="text-[#52B788]">Service:</strong> {submissionMeta.service}</div>
                        <div><strong className="text-[#52B788]">Requested Date:</strong> {submissionMeta.preferredDate}</div>
                        <div><strong className="text-[#52B788]">Requested Window:</strong> {submissionMeta.preferredTime}</div>
                      </div>
                    )}

                    <p className="text-white/60 text-xs font-sans max-w-sm mx-auto mb-8">
                      {submissionMeta?.emailDispatched
                        ? <>An acknowledgement email has been sent to <strong className="text-[#52B788]">{submissionMeta?.email}</strong>.</>
                        : <>Please save your reference code (<strong className="text-[#52B788]">{referenceId}</strong>) for your records.</>}
                    </p>

                    <button
                      onClick={() => {
                        setSubmitted(false);
                        setReferenceId('');
                        setSubmissionMeta(null);
                        setFormState((prev) => ({
                          ...prev,
                          message: '',
                          preferredDate: '',
                          preferredTime: '',
                          propertyAddress: '',
                        }));
                      }}
                      className="px-8 py-3 rounded-full bg-[#52B788] text-[#0A120E] font-bold text-xs uppercase tracking-widest font-sans hover:bg-white transition-all shadow-lg"
                    >
                      Submit Another Request
                    </button>
                  </div>
                ) : (
                  <div className={styles.glassCard}>
                    
                    {/* Live Availability Ticker */}
                    <div className="flex items-center justify-between gap-4 p-3.5 rounded-2xl bg-[#52B788]/15 border border-[#52B788]/40 mb-6">
                      <div className="flex items-center gap-2.5">
                        <span className="w-2.5 h-2.5 rounded-full bg-[#52B788] animate-pulse" />
                        <span className="text-xs font-sans text-[#52B788] font-bold">
                          {leadType === '3d_studio'
                            ? '3D Studio Look Loaded'
                            : leadType === 'quote'
                            ? 'Priority Quote Queue Active'
                            : 'Free Site Measurement Slots Open This Week'}
                        </span>
                      </div>
                      <span className="text-[10px] uppercase font-mono tracking-wider text-white/60 hidden sm:inline">
                        Saskatoon Hub
                      </span>
                    </div>

                    {/* Interactive Mode Switcher: Appointment Booking vs General Enquiry */}
                    <div className="grid grid-cols-2 gap-2 p-1.5 rounded-xl bg-black/35 border border-[#52B788]/25 mb-6" role="tablist" aria-label="Request Type">
                      <button
                        type="button"
                        role="tab"
                        aria-selected={isAppointmentMode}
                        onClick={() => handleModeSwitch('measurement')}
                        className={`flex items-center justify-center gap-2 py-2.5 px-3 rounded-lg text-xs font-sans font-bold uppercase tracking-wider transition-all ${
                          isAppointmentMode
                            ? 'bg-[#52B788] text-[#0A120E] shadow-md'
                            : 'text-white/70 hover:text-white'
                        }`}
                      >
                        <Calendar size={14} />
                        <span>Book Appointment</span>
                      </button>
                      <button
                        type="button"
                        role="tab"
                        aria-selected={!isAppointmentMode}
                        onClick={() => handleModeSwitch(leadType === '3d_studio' || leadType === 'quote' || leadType === 'team' ? leadType : 'general')}
                        className={`flex items-center justify-center gap-2 py-2.5 px-3 rounded-lg text-xs font-sans font-bold uppercase tracking-wider transition-all ${
                          !isAppointmentMode
                            ? 'bg-[#52B788] text-[#0A120E] shadow-md'
                            : 'text-white/70 hover:text-white'
                        }`}
                      >
                        <MessageSquare size={14} />
                        <span>Send Enquiry</span>
                      </button>
                    </div>

                    <div className="flex items-center gap-3 mb-6">
                      <div className="w-10 h-10 rounded-xl bg-[#52B788]/20 border border-[#52B788]/40 flex items-center justify-center text-[#52B788]">
                        <Ruler size={20} />
                      </div>
                      <div>
                        <h3 className="font-serif text-white text-2xl font-bold">
                          {isAppointmentMode
                            ? 'Book Free Site Measurement'
                            : leadType === '3d_studio'
                            ? 'Finalize Your 3D Look'
                            : leadType === 'quote'
                            ? 'Request Product Quote'
                            : leadType === 'team'
                            ? 'Connect With Our Team'
                            : 'Send Us an Enquiry'}
                        </h3>
                        <p className="text-white/60 text-xs font-sans">
                          {isAppointmentMode
                            ? 'Zero cost · Select your preferred date & time · Subject to team confirmation'
                            : 'Zero obligation · Fast reply from our Saskatoon specialists'}
                        </p>
                      </div>
                    </div>

                    {/* Pre-loaded Context Banner (Product Quote or 3D Studio Selection) */}
                    {contextBadge && (
                      <div className="mb-5 p-3.5 rounded-xl bg-[#52B788]/10 border border-[#52B788]/30 text-xs font-sans">
                        <div className="text-[10px] uppercase tracking-[0.18em] text-[#52B788] font-bold mb-0.5">
                          {contextBadge.label}
                        </div>
                        <div className="text-white/90 font-medium leading-snug">
                          {contextBadge.summary}
                        </div>
                      </div>
                    )}

                    {/* Error Banner */}
                    {error && (
                      <div role="alert" className="mb-6 p-4 rounded-xl bg-red-500/15 border border-red-500/40 text-red-200 text-xs font-sans flex items-start gap-3">
                        <AlertCircle size={16} className="text-red-400 shrink-0 mt-0.5" />
                        <div>
                          <strong>Submission Note:</strong> {error}
                        </div>
                      </div>
                    )}

                    <form onSubmit={handleSubmit} noValidate className="space-y-5">
                      {/* Anti-spam Honeypot field (hidden from legitimate humans) */}
                      <div className="hidden" aria-hidden="true" style={{ display: 'none', position: 'absolute', left: '-9999px' }}>
                        <label htmlFor="contact-website">Leave this field blank</label>
                        <input
                          id="contact-website"
                          name="website"
                          type="text"
                          tabIndex={-1}
                          autoComplete="off"
                          value={formState.website}
                          onChange={handleChange}
                        />
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div className="space-y-2">
                          <label htmlFor="contact-name" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                            Full Name *
                          </label>
                          <input
                            id="contact-name"
                            name="name"
                            type="text"
                            required
                            maxLength={100}
                            value={formState.name}
                            onChange={handleChange}
                            placeholder="Jane Smith"
                            className={styles.formInput}
                            aria-invalid={Boolean(fieldErrors.name)}
                          />
                          {fieldErrors.name && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.name}</p>}
                        </div>

                        <div className="space-y-2">
                          <label htmlFor="contact-email" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                            Email Address *
                          </label>
                          <input
                            id="contact-email"
                            name="email"
                            type="email"
                            required
                            maxLength={191}
                            value={formState.email}
                            onChange={handleChange}
                            placeholder="jane@example.com"
                            className={styles.formInput}
                            aria-invalid={Boolean(fieldErrors.email)}
                          />
                          {fieldErrors.email && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.email}</p>}
                        </div>
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                        <div className="space-y-2">
                          <label htmlFor="contact-phone" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                            Phone Number {isAppointmentMode ? '*' : ''}
                          </label>
                          <input
                            id="contact-phone"
                            name="phone"
                            type="tel"
                            required={isAppointmentMode}
                            maxLength={25}
                            value={formState.phone}
                            onChange={handleChange}
                            placeholder="+1 (306) 000-0000"
                            className={styles.formInput}
                            aria-invalid={Boolean(fieldErrors.phone)}
                          />
                          {fieldErrors.phone && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.phone}</p>}
                        </div>

                        <div className="space-y-2">
                          <label htmlFor="contact-service" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                            Service Interested In {isAppointmentMode ? '*' : ''}
                          </label>
                          <select
                            id="contact-service"
                            name="service"
                            value={formState.service}
                            onChange={handleChange}
                            className={styles.formInput}
                          >
                            <option value="" className="bg-[#0A120E] text-white">Select a service...</option>
                            <option className="bg-[#0A120E] text-white">Free In-Home Measurement</option>
                            <option className="bg-[#0A120E] text-white">Free Site Measurement & Consultation</option>
                            <option className="bg-[#0A120E] text-white">Window Blinds & Custom Room Look</option>
                            <option className="bg-[#0A120E] text-white">Window Blinds (Roller, Zebra, Honeycomb)</option>
                            <option className="bg-[#0A120E] text-white">Custom Drapery & Curtains</option>
                            <option className="bg-[#0A120E] text-white">Smart Motorized Shading & Automation</option>
                            <option className="bg-[#0A120E] text-white">Luxury Flooring</option>
                            <option className="bg-[#0A120E] text-white">Full Home Window Treatment Package</option>
                          </select>
                        </div>
                      </div>

                      {isAppointmentMode ? (
                        <>
                          <div className="grid grid-cols-1 md:grid-cols-2 gap-5">
                            <div className="space-y-2">
                              <label htmlFor="contact-date" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                                Preferred Date *
                              </label>
                              <input
                                id="contact-date"
                                name="preferredDate"
                                type="date"
                                required
                                min={todayIso}
                                value={formState.preferredDate}
                                onChange={handleChange}
                                className={styles.formInput}
                                style={{ colorScheme: 'dark' }}
                                aria-invalid={Boolean(fieldErrors.preferredDate)}
                              />
                              {fieldErrors.preferredDate && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.preferredDate}</p>}
                            </div>

                            <div className="space-y-2">
                              <label htmlFor="contact-time" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                                Preferred Time Window *
                              </label>
                              <select
                                id="contact-time"
                                name="preferredTime"
                                required
                                value={formState.preferredTime}
                                onChange={handleChange}
                                className={styles.formInput}
                                aria-invalid={Boolean(fieldErrors.preferredTime)}
                              >
                                <option value="" className="bg-[#0A120E] text-white">Select a time window...</option>
                                {TIME_WINDOWS.map((slot) => (
                                  <option key={slot} value={slot} className="bg-[#0A120E] text-white">
                                    {slot}
                                  </option>
                                ))}
                              </select>
                              {fieldErrors.preferredTime && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.preferredTime}</p>}
                            </div>
                          </div>

                          <div className="space-y-2">
                            <label htmlFor="contact-address" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                              Property Address / Neighbourhood (Optional)
                            </label>
                            <input
                              id="contact-address"
                              name="propertyAddress"
                              type="text"
                              maxLength={255}
                              value={formState.propertyAddress}
                              onChange={handleChange}
                              placeholder="e.g., Rosewood / Stonebridge, Saskatoon"
                              className={styles.formInput}
                            />
                          </div>
                        </>
                      ) : (
                        <div className="space-y-2">
                          <label htmlFor="contact-subject" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                            Subject *
                          </label>
                          <input
                            id="contact-subject"
                            name="subject"
                            type="text"
                            required
                            maxLength={180}
                            value={formState.subject}
                            onChange={handleChange}
                            placeholder="e.g., Quote for Living Room Zebra Blinds"
                            className={styles.formInput}
                            aria-invalid={Boolean(fieldErrors.subject)}
                          />
                          {fieldErrors.subject && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.subject}</p>}
                        </div>
                      )}

                      <div className="space-y-2">
                        <label htmlFor="contact-message" className="text-[11px] uppercase tracking-[0.2em] text-white/70 font-sans font-bold">
                          Tell Us About Your Home Project {isAppointmentMode ? '(Optional)' : '*'}
                        </label>
                        <textarea
                          id="contact-message"
                          name="message"
                          rows={4}
                          required={!isAppointmentMode}
                          maxLength={3000}
                          value={formState.message}
                          onChange={handleChange}
                          placeholder="Number of windows, room types, preferred style, estimated timeframe..."
                          className={`${styles.formInput} resize-none`}
                          aria-invalid={Boolean(fieldErrors.message)}
                        />
                        {fieldErrors.message && <p className="text-red-300 text-[11px] font-sans">{fieldErrors.message}</p>}
                      </div>

                      <button
                        type="submit"
                        id="contact-submit"
                        disabled={loading}
                        className={`${styles.primaryBtn} ${loading ? 'opacity-70 cursor-wait' : ''}`}
                      >
                        <span className="flex items-center justify-center gap-3">
                          {loading ? (
                            <>
                              <Loader2 size={16} className="animate-spin text-[#0A120E]" />
                              <span>Transmitting Request...</span>
                            </>
                          ) : (
                            <>
                              <span>
                                {isAppointmentMode
                                  ? 'Request Appointment'
                                  : leadType === 'quote'
                                  ? 'Request Price Quote'
                                  : leadType === 'team'
                                  ? 'Connect With Design Team'
                                  : 'Send Enquiry'}
                              </span>
                              <Send size={15} />
                            </>
                          )}
                        </span>
                      </button>

                      <div className="flex items-center justify-center gap-6 pt-2 text-[#52B788] text-[11px] font-sans">
                        <span className="flex items-center gap-1.5">
                          <ShieldCheck size={14} /> Free Site Measurement
                        </span>
                        <span className="flex items-center gap-1.5">
                          <CheckCircle2 size={14} /> No Obligation Quote
                        </span>
                      </div>
                    </form>
                  </div>
                )}
              </motion.div>

            </div>
          </div>
        </section>

        {/* 4. Section 3 (Interactive Emerald FAQ Section) */}
        <section className="px-6 md:px-12 py-20 relative z-10">
          <div className="max-w-4xl mx-auto">
            <div className="text-center mb-14">
              <span className="text-[10px] uppercase font-bold tracking-[0.25em] text-[#52B788] mb-3 block font-sans">
                Clear Answers · Customer Assurance
              </span>
              <h2 className="font-serif text-white text-3xl md:text-4xl font-bold">Frequently Asked Questions</h2>
            </div>

            <div className="space-y-4">
              {faqItems.slice(0, 6).map((item, i) => (
                <div
                  key={i}
                  className="rounded-2xl bg-white/[0.02] border border-[#52B788]/25 overflow-hidden transition-all duration-300 hover:border-[#52B788]/60"
                >
                  <button
                    onClick={() => setExpandedFaq(expandedFaq === i ? null : i)}
                    className="w-full flex items-center justify-between gap-6 p-6 text-left"
                    aria-expanded={expandedFaq === i}
                  >
                    <span className={`font-sans text-base font-semibold transition-colors ${expandedFaq === i ? 'text-[#52B788]' : 'text-white'}`}>
                      {item.q}
                    </span>
                    <div className={`w-8 h-8 rounded-full bg-[#52B788]/15 border border-[#52B788]/35 flex items-center justify-center text-[#52B788] flex-shrink-0 transition-transform duration-300 ${expandedFaq === i ? 'rotate-180 bg-[#52B788] text-[#0A120E]' : ''}`}>
                      <ChevronDown size={16} />
                    </div>
                  </button>

                  <AnimatePresence initial={false}>
                    {expandedFaq === i && (
                      <motion.div
                        initial={{ height: 0, opacity: 0 }}
                        animate={{ height: 'auto', opacity: 1 }}
                        exit={{ height: 0, opacity: 0 }}
                        transition={{ duration: 0.35, ease: [0.16, 1, 0.3, 1] }}
                        className="overflow-hidden"
                      >
                        <div className="px-6 pb-6 pt-1 text-white/80 text-sm font-sans leading-relaxed border-t border-white/10">
                          {item.a}
                        </div>
                      </motion.div>
                    )}
                  </AnimatePresence>
                </div>
              ))}
            </div>
          </div>
        </section>

      </div>
    </PageTransition>
  );
};

export default Contact;
