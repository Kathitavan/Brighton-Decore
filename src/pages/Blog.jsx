// src/pages/Blog.jsx
// Brighton Decor Canada — Design Ideas / Blog (Theme: Publisher's Editorial Magazine - Cream Paper & Terracotta)
import React, { useState, useRef, useEffect } from 'react';
import { motion, AnimatePresence, useInView } from 'framer-motion';
import { useNavigate } from 'react-router-dom';
import PageTransition from '../components/common/PageTransition';
import SEO from '../components/common/SEO';
import { blogPosts, blogCategories } from '../data/blogPosts';
import useModalScroll from '../hooks/useModalScroll';
import { ArrowRight, Clock, BookOpen, X, Calendar } from 'lucide-react';
import styles from '../styles/pages/blog.module.css';

const Blog = () => {
  const navigate = useNavigate();
  const [activeCategory, setActiveCategory] = useState('All');
  const [selectedPost, setSelectedPost] = useState(null);
  const ref = useRef(null);
  const isInView = useInView(ref, { once: true, margin: '-80px' });

  useModalScroll(Boolean(selectedPost));

  useEffect(() => {
    const onKeyDown = (e) => {
      if (e.key === 'Escape' && selectedPost) {
        setSelectedPost(null);
      }
    };
    window.addEventListener('keydown', onKeyDown);
    return () => window.removeEventListener('keydown', onKeyDown);
  }, [selectedPost]);

  const filtered = activeCategory === 'All'
    ? blogPosts
    : blogPosts.filter((p) => p.category === activeCategory);

  return (
    <PageTransition>
      <SEO
        title="Interior Design Ideas & Window Covering Trends"
        description="Read expert guides, Canadian design trends, light-control tips, and custom window decor advice from the master artisans at Brighton Decor Ltd."
      />
      <div className={styles.blogPage}>
        {/* Header */}
        <section className="relative pt-36 pb-20 px-6 md:px-12 border-b border-[#261C14]/10 bg-[#FBF9F4]">
          <div className="max-w-7xl mx-auto">
            <motion.div
              initial={{ opacity: 0, y: 24 }}
              animate={{ opacity: 1, y: 0 }}
              transition={{ duration: 0.7 }}
              className="max-w-3xl"
            >
              <div className="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full bg-[#D96B43]/10 border border-[#D96B43]/25 text-[#D96B43] text-[10px] uppercase font-bold tracking-[0.25em] mb-4">
                <BookOpen size={13} />
                <span>Editorial Journal</span>
              </div>
              <h1
                className="font-serif text-[#261C14] font-light leading-tight mb-6"
                style={{ fontSize: 'clamp(2.5rem, 5vw, 4.5rem)' }}
              >
                Interior Design Ideas<br />
                <span className="italic text-[#D96B43]">&amp; Architectural Insights</span>
              </h1>
              <p className="text-[#261C14]/75 text-lg md:text-xl font-sans font-light leading-relaxed">
                Expert tips, trends, and material guides for Canadian homeowners — from light-control window choices to enduring hardwood finishes.
              </p>
            </motion.div>
          </div>
        </section>

        {/* Blog Article Grid */}
        <section ref={ref} className="py-16 md:py-24 px-6 md:px-12 bg-[#F6F3EB]">
          <div className="max-w-7xl mx-auto">
            {/* Category Filter Pills */}
            <motion.div
              initial={{ opacity: 0, y: 16 }}
              animate={isInView ? { opacity: 1, y: 0 } : {}}
              className="flex flex-wrap items-center gap-3 mb-12"
            >
              {blogCategories.map((cat) => (
                <button
                  type="button"
                  key={cat}
                  onClick={() => setActiveCategory(cat)}
                  className={`px-6 py-2.5 rounded-full text-xs uppercase tracking-[0.18em] font-bold font-sans transition-all duration-300 ${
                    activeCategory === cat
                      ? 'bg-[#261C14] text-[#FBF9F4] shadow-lg scale-105'
                      : 'bg-white border border-[#261C14]/15 text-[#261C14]/70 hover:border-[#D96B43] hover:text-[#D96B43]'
                  }`}
                >
                  {cat}
                </button>
              ))}
            </motion.div>

            {/* Posts Grid */}
            <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-8">
              {filtered.map((post, i) => (
                <motion.article
                  key={post.id}
                  initial={{ opacity: 0, y: 24 }}
                  animate={isInView ? { opacity: 1, y: 0 } : {}}
                  transition={{ duration: 0.55, delay: i * 0.08 }}
                  onClick={() => setSelectedPost(post)}
                  className="group cursor-pointer bg-white border border-[#261C14]/12 rounded-2xl overflow-hidden hover:border-[#D96B43] transition-all duration-500 flex flex-col justify-between shadow-sm hover:shadow-xl"
                >
                  <div>
                    {/* Image */}
                    <div className="aspect-[16/10] overflow-hidden bg-[#FBF9F4] relative">
                      <img
                        src={post.image}
                        alt={post.title}
                        className="w-full h-full object-cover transition-transform duration-700 group-hover:scale-105"
                        loading="lazy"
                        decoding="async"
                        onError={(e) => {
                          e.target.src = '/assets/imgs/common/placeholder.jpg';
                        }}
                      />
                    </div>
                    {/* Meta & Title Body */}
                    <div className="p-6">
                      <div className="flex items-center justify-between mb-3">
                        <span className="text-[10px] uppercase tracking-[0.2em] font-bold text-[#D96B43] font-sans">
                          {post.category}
                        </span>
                        <span className="flex items-center gap-1 text-[#261C14]/50 text-[11px] font-sans">
                          <Clock size={11} className="text-[#D96B43]" />
                          {post.readTime}
                        </span>
                      </div>
                      <h2 className="font-serif text-[#261C14] text-xl font-medium mb-3 group-hover:text-[#D96B43] transition-colors leading-snug">
                        {post.title}
                      </h2>
                      <p className="text-[#261C14]/65 text-xs font-sans font-light leading-relaxed mb-4">
                        {post.excerpt}
                      </p>
                    </div>
                  </div>

                  <div className="px-6 pb-6 pt-2">
                    <button
                      type="button"
                      onClick={(e) => {
                        e.stopPropagation();
                        setSelectedPost(post);
                      }}
                      className="flex items-center gap-2 text-[11px] uppercase tracking-[0.18em] font-bold text-[#D96B43] font-sans group-hover:text-[#261C14] transition-colors"
                    >
                      <span>Read Article</span>
                      <ArrowRight size={13} className="group-hover:translate-x-1.5 transition-transform" />
                    </button>
                  </div>
                </motion.article>
              ))}
            </div>
          </div>
        </section>

        {/* CTA Banner */}
        <section className="py-20 px-6 md:px-12 bg-[#261C14] text-[#FBF9F4] text-center">
          <div className="max-w-2xl mx-auto">
            <h2 className="font-serif text-[#FBF9F4] text-3xl md:text-4xl font-light mb-4">
              Need expert advice for your home?
            </h2>
            <p className="text-[#FBF9F4]/75 mb-8 text-base font-sans font-light">
              Talk to our design specialists — free consultation and in-home site measurement included.
            </p>
            <button
              type="button"
              onClick={() => navigate('/contact?type=measurement#contact-form', { state: { type: 'measurement', navToken: Date.now() } })}
              className="group inline-flex items-center gap-3 bg-[#D96B43] text-[#FBF9F4] px-8 py-4 rounded-full text-xs uppercase tracking-[0.2em] font-bold font-sans hover:bg-white hover:text-[#261C14] transition-all shadow-xl"
            >
              <span>Book Free Consultation</span>
              <ArrowRight size={15} className="group-hover:translate-x-1 transition-transform" />
            </button>
          </div>
        </section>
      </div>

      {/* Article Reader Modal */}
      <AnimatePresence>
        {selectedPost && (
          <div
            className="fixed inset-0 z-[250] flex items-center justify-center p-4 sm:p-6"
            role="dialog"
            aria-modal="true"
            aria-label={selectedPost.title}
            data-lenis-prevent
          >
            <motion.div
              initial={{ opacity: 0 }}
              animate={{ opacity: 1 }}
              exit={{ opacity: 0 }}
              onClick={() => setSelectedPost(null)}
              className="fixed inset-0 bg-black/75 backdrop-blur-sm"
            />
            <motion.div
              initial={{ opacity: 0, y: 20, scale: 0.97 }}
              animate={{ opacity: 1, y: 0, scale: 1 }}
              exit={{ opacity: 0, y: 20, scale: 0.97 }}
              className="relative z-10 w-full max-w-2xl max-h-[88vh] bg-[#FBF9F4] text-[#261C14] rounded-2xl overflow-y-auto modal-scroll-area shadow-2xl border border-[#261C14]/15"
              data-lenis-prevent
            >
              <div className="relative aspect-[16/9] bg-[#EAE3D2]">
                <img
                  src={selectedPost.image}
                  alt={selectedPost.title}
                  className="w-full h-full object-cover"
                />
                <button
                  type="button"
                  onClick={() => setSelectedPost(null)}
                  aria-label="Close article"
                  className="absolute top-4 right-4 w-10 h-10 rounded-full bg-[#261C14]/85 text-[#FBF9F4] flex items-center justify-center hover:bg-[#D96B43] transition-colors"
                >
                  <X size={18} />
                </button>
              </div>
              <div className="p-6 sm:p-8 space-y-5">
                <div className="flex flex-wrap items-center gap-4 text-xs font-sans text-[#261C14]/60">
                  <span className="uppercase tracking-[0.18em] font-bold text-[#D96B43]">{selectedPost.category}</span>
                  <span className="flex items-center gap-1"><Calendar size={12} /> {selectedPost.date}</span>
                  <span className="flex items-center gap-1"><Clock size={12} /> {selectedPost.readTime}</span>
                </div>
                <h2 className="font-serif text-2xl sm:text-3xl font-medium leading-snug">{selectedPost.title}</h2>
                <p className="text-sm sm:text-base leading-relaxed text-[#261C14]/85 font-sans">
                  {selectedPost.excerpt}
                </p>
                <p className="text-sm leading-relaxed text-[#261C14]/75 font-sans">
                  Every space balances natural daylight, architectural sightlines, privacy, and seasonal thermal comfort differently. Our Saskatoon design team brings curated material samples directly to your home so you can compare fabrics, opacities, and finishes under your actual lighting before fabrication begins.
                </p>
                <div className="pt-4 border-t border-[#261C14]/10 flex flex-wrap gap-3">
                  <button
                    type="button"
                    onClick={() => {
                      const postTitle = selectedPost.title;
                      const postCategory = selectedPost.category;
                      setSelectedPost(null);
                      navigate('/contact?type=measurement#contact-form', {
                        state: {
                          type: 'measurement',
                          serviceName: 'Free Site Measurement & Consultation',
                          message: `Booking consultation after reading "${postTitle}" (${postCategory}).`,
                          navToken: Date.now(),
                        },
                      });
                    }}
                    className="inline-flex items-center gap-2 bg-[#261C14] text-[#FBF9F4] px-6 py-3 rounded-full text-xs uppercase tracking-[0.16em] font-bold hover:bg-[#D96B43] transition-colors"
                  >
                    <span>Book Free Measurement</span>
                    <ArrowRight size={14} />
                  </button>
                  <button
                    type="button"
                    onClick={() => {
                      setSelectedPost(null);
                      navigate('/room-viewer');
                    }}
                    className="inline-flex items-center gap-2 border border-[#261C14]/25 px-6 py-3 rounded-full text-xs uppercase tracking-[0.16em] font-bold hover:border-[#D96B43] hover:text-[#D96B43] transition-colors"
                  >
                    <span>Try in 3D Studio</span>
                  </button>
                </div>
              </div>
            </motion.div>
          </div>
        )}
      </AnimatePresence>
    </PageTransition>
  );
};

export default Blog;
