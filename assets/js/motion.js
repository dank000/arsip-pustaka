/* assets/js/motion.js - Helper Ringan: Stagger, Scroll Reveal, Rolling Numbers, & Exit Animation */
(function () {
  const prefersReduced =
    window.matchMedia &&
    window.matchMedia("(prefers-reduced-motion: reduce)").matches;

  // Format angka lokal agar hasil Rolling Numbers tetap rapi (bulat / desimal / persen / ms)
  function formatRolledValue(val, decimals, prefix, suffix, useLocale) {
    let formatted;
    if (decimals > 0) {
      formatted = val.toFixed(decimals);
    } else {
      const rounded = Math.round(val);
      formatted = useLocale ? rounded.toLocaleString("id-ID") : String(rounded);
    }
    return (prefix || "") + formatted + (suffix || "");
  }

  // Rolling Number menggunakan requestAnimationFrame (60fps, tanpa library luar)
  function rollNumber(el, targetVal, opts = {}) {
    if (!el) return;
    const end = Number(targetVal);
    if (Number.isNaN(end)) return;

    const decimals = opts.decimals ?? (String(targetVal).includes(".") ? 2 : 0);
    const prefix = opts.prefix ?? (el.dataset.rollPrefix || "");
    const suffix = opts.suffix ?? (el.dataset.rollSuffix || "");
    const useLocale = opts.locale !== false;
    const duration = opts.duration ?? 550;

    if (prefersReduced || duration <= 0) {
      el.textContent = formatRolledValue(
        end,
        decimals,
        prefix,
        suffix,
        useLocale,
      );
      return;
    }

    const start = Number(opts.start ?? 0);
    const startTime = performance.now();

    function step(now) {
      const elapsed = now - startTime;
      const t = Math.min(1, elapsed / duration);
      const eased = 1 - Math.pow(1 - t, 3); // easeOutCubic
      const current = start + (end - start) * eased;
      el.textContent = formatRolledValue(
        current,
        decimals,
        prefix,
        suffix,
        useLocale,
      );
      if (t < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }

  // Helper Exit Animation untuk menghapus elemen / baris tabel dengan mulus
  function exitAndRemove(el, callback) {
    if (!el) return;
    if (prefersReduced) {
      el.remove();
      if (typeof callback === "function") callback();
      return;
    }
    el.classList.add("motion-exit");
    setTimeout(() => {
      el.remove();
      if (typeof callback === "function") callback();
    }, 185);
  }

  // Ekspos ke global agar bisa dipakai di halaman lain (dashboard.php, scan_ocr.php, arsip_buku.php)
  window.AksaraMotion = { rollNumber, exitAndRemove, prefersReduced };

  document.addEventListener("DOMContentLoaded", function () {
    // 1. Stagger otomatis untuk kartu utama (dibatasi 8 elemen pertama agar tidak berat)
    if (!prefersReduced) {
      const cards = document.querySelectorAll(
        ".main-content .card, .europeana-hero",
      );
      const maxStagger = Math.min(cards.length, 8);
      for (let i = 0; i < maxStagger; i++) {
        cards[i].style.setProperty("--stagger-delay", i * 45 + "ms");
        cards[i].classList.add("motion-stagger-in");
      }
    }

    // 2. Scroll Reveal menggunakan IntersectionObserver
    const revealEls = document.querySelectorAll("[data-reveal]");
    if (revealEls.length) {
      if (prefersReduced || !("IntersectionObserver" in window)) {
        revealEls.forEach((el) => el.classList.add("is-revealed"));
      } else {
        const io = new IntersectionObserver(
          (entries, obs) => {
            entries.forEach((entry) => {
              if (!entry.isIntersecting) return;
              entry.target.classList.add("is-revealed");
              obs.unobserve(entry.target);
            });
          },
          { threshold: 0.08, rootMargin: "0px 0px -20px 0px" },
        );
        revealEls.forEach((el) => io.observe(el));
      }
    }

    // 3. Auto-Run Rolling Numbers untuk elemen yang memiliki atribut data-roll
    document.querySelectorAll("[data-roll]").forEach((el) => {
      const raw =
        el.dataset.roll !== ""
          ? el.dataset.roll
          : el.textContent.replace(/[^\d.-]/g, "");
      const num = parseFloat(raw);
      if (!Number.isNaN(num)) {
        const dec = el.dataset.rollDecimals
          ? parseInt(el.dataset.rollDecimals, 10)
          : raw.includes(".")
            ? 1
            : 0;
        rollNumber(el, num, { decimals: dec });
      }
    });
  });
})();
