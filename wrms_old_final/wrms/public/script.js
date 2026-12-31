/* ==========================================================================
   WRMS — Wholesale & Retailer Management System
   Shared site-wide JavaScript
   Include this file on every page:  <script src="script.js"></script>
   (from a sub-folder like Products/ or wholesaler/ use "../script.js")
   ========================================================================== */

const WRMS = (function () {
  "use strict";

  /* ------------------------------------------------------------------ *
   *  0. PATH HELPERS — resolve from script.js so nested pages always use
   *     the correct public root for APIs, navigation, and uploaded images.
   * ------------------------------------------------------------------ */
  // Resolve every application URL from this shared script's own location.
  // This avoids relative-path failures when the page is inside Products/,
  // retailer/, or wholesaler/ (and also works if those folders are renamed).
  const SCRIPT_URL = new URL(document.currentScript.src, window.location.href);
  const APP_BASE_URL = new URL(".", SCRIPT_URL);
  const ROOT = APP_BASE_URL.href;

  const PATHS = {
    home: new URL("index.html", APP_BASE_URL).href,
    login: new URL("login.html", APP_BASE_URL).href,
    register: new URL("register.html", APP_BASE_URL).href,
    products: new URL("Products/products.html", APP_BASE_URL).href,
    wholesalerDashboard: new URL("wholesaler/dashboard.html", APP_BASE_URL).href,
    retailerDashboard: new URL("retailer/dashboard.html", APP_BASE_URL).href
  };

  function goto(key) {
    if (PATHS[key]) window.location.href = PATHS[key];
  }

  /* ------------------------------------------------------------------ *
   *  1. PRODUCT CATALOG (placeholder, the real list comes from the database)
   * ------------------------------------------------------------------ */
  const PRODUCTS = [
    { id: 1, name: "Basmati Rice (25kg)", cat: "grocery", price: 3200, stock: 48, icon: "🌾" },
    { id: 2, name: "Sunflower Cooking Oil (5L)", cat: "grocery", price: 1450, stock: 6, icon: "🛢️" },
    { id: 3, name: "Instant Noodles (Carton)", cat: "grocery", price: 980, stock: 120, icon: "🍜" },
    { id: 4, name: "LED Bulb 9W (Pack of 10)", cat: "electronics", price: 1650, stock: 32, icon: "💡" },
    { id: 5, name: "Bluetooth Speaker", cat: "electronics", price: 2800, stock: 4, icon: "🔊" },
    { id: 6, name: "Extension Board 6-Socket", cat: "electronics", price: 650, stock: 60, icon: "🔌" },
    { id: 7, name: "Cotton T-Shirt (Pack of 12)", cat: "clothing", price: 4200, stock: 25, icon: "👕" },
    { id: 8, name: "Denim Jeans (Pack of 6)", cat: "clothing", price: 6900, stock: 3, icon: "👖" },
    { id: 9, name: "Woolen Shawl", cat: "clothing", price: 1200, stock: 40, icon: "🧣" },
    { id: 10, name: "Steel Hammer Set", cat: "hardware", price: 1350, stock: 18, icon: "🔨" },
    { id: 11, name: "PVC Pipe (10ft, Pack of 5)", cat: "hardware", price: 2100, stock: 0, icon: "🔧" },
    { id: 12, name: "Padlock Set (Pack of 4)", cat: "hardware", price: 890, stock: 55, icon: "🔒" },
    { id: 13, name: "A4 Paper Ream (Box of 5)", cat: "stationery", price: 2450, stock: 70, icon: "📄" },
    { id: 14, name: "Ballpoint Pens (Box of 50)", cat: "stationery", price: 750, stock: 8, icon: "🖊️" },
    { id: 15, name: "Notebook Set (Pack of 20)", cat: "stationery", price: 1600, stock: 33, icon: "📓" },
    { id: 16, name: "Basmati Rice (10kg)", cat: "grocery", price: 1400, stock: 65, icon: "🌾" }
  ];
  function getProduct(id) {
    return PRODUCTS.find(p => p.id === Number(id));
  }

  /* ---- price + discount helpers (the server does the real calculation, these only show it) ---- */
  function money(n) {
    return "Rs. " + Number(n || 0).toLocaleString(undefined, { maximumFractionDigits: 2 });
  }
  // price one unit is sold for, after the discount
  function unitPrice(p) {
    return p && p.finalPrice !== undefined ? Number(p.finalPrice) : Number(p ? p.price : 0);
  }
  // amount deducted from one unit
  function unitSaved(p) {
    return Math.max(0, Number(p.price) - unitPrice(p));
  }
  function hasDiscount(p) {
    return !!p && Number(p.discount) > 0;
  }
  // html for the price area: final price, struck-through original price, % badge, "You save"
  function priceHtml(p, opts) {
    opts = opts || {};
    if (!hasDiscount(p)) return `<span class="wrms-price-final">${money(p.price)}</span>`;
    return `<span class="wrms-price-final">${money(unitPrice(p))}</span>
      <span class="wrms-price-old">${money(p.price)}</span>
      <span class="wrms-discount-badge">${Number(p.discount)}% OFF</span>
      ${opts.noSave ? "" : `<div class="wrms-price-save">You save ${money(unitSaved(p))} per unit</div>`}`;
  }

  /* deterministic "rating" per product id, so it never re-randomizes */
  function ratingFor(id) {
    const seed = (Number(id) * 2654435761) % 2147483647;
    return (3.5 + (seed % 15) / 10).toFixed(1); // 3.5 - 4.9
  }
  function reviewCountFor(id) {
    const seed = (Number(id) * 40503) % 2147483647;
    return 20 + (seed % 480);
  }
  function renderStars(id) {
    const rating = ratingFor(id);
    const full = Math.round(rating);
    let stars = "";
    for (let i = 1; i <= 5; i++) stars += i <= full ? "★" : "☆";
    return `<span class="wrms-stars" title="${rating} out of 5">${stars}</span>
            <span class="wrms-rating-num">${rating}</span>
            <span class="wrms-review-count">(${reviewCountFor(id)})</span>`;
  }

  /* ------------------------------------------------------------------ *
   *  2. LOCAL STORAGE KEYS
   * ------------------------------------------------------------------ */
  const KEYS = {
    cart: "wrms_cart",
    wishlist: "wrms_wishlist",
    recent: "wrms_recently_viewed",
    session: "wrms_currentUser",
    orders: "wrms_orders"
  };

  function read(key, fallback) {
    try {
      const v = JSON.parse(localStorage.getItem(key));
      return v === null || v === undefined ? fallback : v;
    } catch (e) {
      return fallback;
    }
  }
  function write(key, value) {
    localStorage.setItem(key, JSON.stringify(value));
  }

  /* ------------------------------------------------------------------ *
   *  3. TOAST NOTIFICATIONS  (Amazon-style corner alerts, replaces alert())
   * ------------------------------------------------------------------ */
  function ensureToastContainer() {
    let c = document.getElementById("wrmsToastContainer");
    if (!c) {
      c = document.createElement("div");
      c.id = "wrmsToastContainer";
      c.className = "wrms-toast-container";
      document.body.appendChild(c);
    }
    return c;
  }
  function toast(message, type, duration) {
    type = type || "info";
    duration = duration || 3200;
    const c = ensureToastContainer();
    const el = document.createElement("div");
    el.className = "wrms-toast wrms-toast-" + type;
    const icons = { success: "✅", error: "⚠️", info: "ℹ️", cart: "🛒" };
    el.innerHTML = `<span class="wrms-toast-icon">${icons[type] || icons.info}</span><span>${message}</span>`;
    c.appendChild(el);
    requestAnimationFrame(() => el.classList.add("show"));
    setTimeout(() => {
      el.classList.remove("show");
      setTimeout(() => el.remove(), 300);
    }, duration);
  }

  /* ------------------------------------------------------------------ *
   *  4. CART  (shared badge sync — products.html owns the full cart UI)
   * ------------------------------------------------------------------ */
  function getCart() { return read(KEYS.cart, {}); }
  function cartCount() {
    const cart = getCart();
    // products that were deleted are not counted
    return Object.keys(cart).filter(id => getProduct(id)).reduce((s, id) => s + cart[id], 0);
  }
  function updateCartBadges() {
    const count = cartCount();
    document.querySelectorAll("#cartCount, .cart-count, .wrms-cart-badge").forEach(el => {
      el.textContent = count;
    });
  }
  function addToCart(id, qty) {
    qty = qty || 1;
    const cart = getCart();
    const p = getProduct(id);
    if (p && (cart[id] || 0) + qty > p.stock) {
      toast(p.stock === 0 ? "This product is out of stock." : `Only ${p.stock} in stock, you can't add more.`, "error");
      return false;
    }
    cart[id] = (cart[id] || 0) + qty;
    write(KEYS.cart, cart);
    updateCartBadges();
    window.dispatchEvent(new CustomEvent("wrms:cart"));
    return true;
  }

  /* ------------------------------------------------------------------ *
   *  5. TALKING TO THE PHP SERVER
   *  The database on the server is the real data. localStorage is only a
   *  copy so the pages can still read things without waiting.
   * ------------------------------------------------------------------ */
  const API = new URL("api/", APP_BASE_URL).href;

  // small wrapper around fetch, always gives back the json
  // (on errors the json looks like { ok:false, message:"..." })
  async function api(file, options) {
    options = options || {};
    const req = { method: options.method || "GET", credentials: "same-origin", headers: {} };
    if (options.form) {
      // form with a file in it, the browser sets the content type itself
      req.headers["X-Requested-With"] = "XMLHttpRequest";
      req.body = options.form;
    } else if (options.body !== undefined) {
      req.headers["Content-Type"] = "application/json";
      req.body = JSON.stringify(options.body);
    }
    try {
      const requestUrl = new URL(file, API).href;
      // Product catalogue data changes when wholesalers add/edit products.
      // Do not let the browser reuse a stale cached API response.
      const res = await fetch(requestUrl, { ...req, cache: "no-store" });
      return await res.json();
    } catch (e) {
      return { ok: false, message: "Could not reach the server." };
    }
  }

  /* the product picture: the uploaded photo if there is one, otherwise the emoji icon.
     size is optional (in px), without it the image fills its box */
  function thumb(p, size) {
    const box = size ? `width:${size}px;height:${size}px;` : "width:100%;height:100%;";
    const fallback = String(p.icon || "📦").replace(/[&<>"']/g, "");
    if (!p.image) return fallback;

    // Product image paths are stored relative to public/ (uploads/products/...).
    // Resolve against script.js, not the current nested page URL, so images load
    // consistently in Products/, retailer/, and wholesaler/ pages.
    const imagePath = String(p.image).replace(/^\/+/, "");
    const src = new URL(imagePath, APP_BASE_URL).href;
    const safeName = String(p.name || "").replace(/[&<>"']/g, "");
    // object-fit:contain = the whole picture at its original proportions (never cropped)
    return `<img class="wrms-zoomable" src="${src}" data-full="${src}" data-name="${safeName}" alt="${fallback}" loading="lazy" onerror="console.error('WRMS product image failed to load:', this.src);this.replaceWith(document.createTextNode(this.alt || '📦'))" style="${box}max-width:100%;max-height:100%;object-fit:contain;border-radius:8px;vertical-align:middle;cursor:zoom-in;">`;
  }

  /* ------------------------------------------------------------------ *
   *  6. PRODUCTS (loaded from the database)
   * ------------------------------------------------------------------ */
  async function loadProducts() {
    const data = await api("products.php");
    if (data.ok) {
      PRODUCTS.splice(0, PRODUCTS.length, ...data.products);
    }
    return PRODUCTS;
  }

  /* ------------------------------------------------------------------ *
   *  7. WISHLIST
   * ------------------------------------------------------------------ */
  function getWishlist() { return read(KEYS.wishlist, []); }
  // heart icon drawn as SVG (the white-heart emoji is almost invisible on a white button
  // and looks different on every device)
  function heartIcon(on, size) {
    size = size || 18;
    const c = on ? "#e11d48" : "#5b6478";
    return `<svg viewBox="0 0 24 24" width="${size}" height="${size}" aria-hidden="true" style="display:block;pointer-events:none"><path d="M12 21.35l-1.45-1.32C5.4 15.36 2 12.28 2 8.5 2 5.42 4.42 3 7.5 3c1.74 0 3.41.81 4.5 2.09C13.09 3.81 14.76 3 16.5 3 19.58 3 22 5.42 22 8.5c0 3.78-3.4 6.86-8.55 11.54L12 21.35z" fill="${on ? c : "none"}" stroke="${c}" stroke-width="2" stroke-linejoin="round"/></svg>`;
  }
  function isWished(id) { return getWishlist().includes(Number(id)); }
  function isRetailer() {
    const u = currentUser();
    return !!u && u.role === "retailer";
  }
  // Wishlist lives on the server (only logged in retailers have one). The browser copy is
  // always replaced by the list the server sends back, so both always match.
  // Returns true (added), false (removed) or null (not allowed / failed).
  let wishlistBusy = false;
  async function toggleWishlist(id) {
    id = Number(id);
    if (!isRetailer()) {
      toast("Please login as a retailer to use the wishlist.", "error");
      return null;
    }
    if (wishlistBusy) return null;            // ignore double clicks while the server is answering
    wishlistBusy = true;
    try {
      const res = await api("wishlist.php", { method: "POST", body: { product_id: id, wished: !isWished(id) } });
      if (!res.ok) {
        if (/login/i.test(res.message || "")) {
          // the server no longer treats us as a logged in, approved retailer
          [KEYS.session, KEYS.wishlist, KEYS.recent, KEYS.orders].forEach(k => localStorage.removeItem(k));
          updateWishlistBadges();
          toast("Your session ended or your account is not approved by the wholesaler yet. Please log in again.", "error", 5000);
          setTimeout(() => { window.location.href = PATHS.login + "?role=retailer"; }, 2500);
        } else {
          toast(res.message || "Could not update your wishlist.", "error");
        }
        return null;
      }
      write(KEYS.wishlist, (res.wishlist || []).map(Number));
      updateWishlistBadges();
      const p = getProduct(id);
      toast(res.added ? `Added "${p ? p.name : "item"}" to your wishlist ❤️` : "Removed from wishlist", res.added ? "success" : "info");
      window.dispatchEvent(new CustomEvent("wrms:wishlist", { detail: { id, added: res.added } }));
      return res.added;
    } finally {
      wishlistBusy = false;
    }
  }
  // re-read the wishlist from the server (used by the products page refresh)
  async function refreshWishlist() {
    if (!isRetailer()) return getWishlist();
    const w = await api("wishlist.php");
    if (w.ok) write(KEYS.wishlist, w.wishlist.map(Number));
    updateWishlistBadges();
    return getWishlist();
  }
  function updateWishlistBadges() {
    const count = getWishlist().filter(id => getProduct(id)).length;
    document.querySelectorAll(".wrms-wishlist-badge").forEach(el => (el.textContent = count));
  }

  /* ------------------------------------------------------------------ *
   *  8. RECENTLY VIEWED
   * ------------------------------------------------------------------ */
  function trackView(id) {
    id = Number(id);
    let list = read(KEYS.recent, []).filter(x => x !== id);
    list.unshift(id);
    list = list.slice(0, 8);
    write(KEYS.recent, list);
    if (isRetailer()) api("recent.php", { method: "POST", body: { product_id: id } });
  }
  function getRecentlyViewed() {
    return read(KEYS.recent, []).map(getProduct).filter(Boolean);
  }

  /* ------------------------------------------------------------------ *
   *  9. AUTH (real login through PHP sessions)
   * ------------------------------------------------------------------ */
  async function registerUser(data) {
    return await api("auth.php?action=register", { method: "POST", body: data });
  }

  async function loginUser(email, password, role) {
    const res = await api("auth.php?action=login", { method: "POST", body: { email, password, role } });
    if (res.ok) {
      write(KEYS.session, res.user);
      await refreshUserData();
    }
    return res;
  }

  function currentUser() { return read(KEYS.session, null); }

  async function logout() {
    await api("auth.php?action=logout", { method: "POST", body: {} });
    [KEYS.session, KEYS.wishlist, KEYS.recent, KEYS.orders].forEach(k => localStorage.removeItem(k));
    toast("You have been logged out.", "info");
    setTimeout(() => goto("home"), 600);
  }

  /** Call on protected pages. roles = array like ["wholesaler"] or ["wholesaler","retailer"] */
  function requireRole(roles) {
    const user = currentUser();
    if (!user || !roles.includes(user.role)) {
      toast("Please login to continue.", "error");
      setTimeout(() => goto("login"), 700);
      return null;
    }
    return user;
  }

  /* ------------------------------------------------------------------ *
   * 10. ORDERS
   * ------------------------------------------------------------------ */
  function getOrders() { return read(KEYS.orders, []); }

  async function fetchOrders() {
    const data = await api("orders.php");
    if (data.ok) write(KEYS.orders, data.orders);
    return getOrders();
  }

  // items = [{ id, qty }, ...]  (the price is looked up again on the server)
  async function placeOrder(items) {
    const cleaned = items.map(i => ({ id: i.id, qty: i.qty }));
    const res = await api("orders.php", { method: "POST", body: { items: cleaned } });
    if (res.ok) await fetchOrders();
    return res;
  }

  async function updateOrderStatus(dbId, status) {
    const res = await api("orders.php", { method: "PATCH", body: { id: dbId, status } });
    if (res.ok) {
      await fetchOrders();
      await loadProducts();   // stock changes when an order gets approved
    }
    return res;
  }

  function invoiceUrl(orderId) {
    const url = new URL("invoice.php", API);
    url.searchParams.set("order", String(orderId));
    return url.href;
  }

  /* pull this user's saved stuff from the server into the local copy */
  async function refreshUserData() {
    const user = currentUser();
    if (!user) return;
    await fetchOrders();
    if (user.role === "retailer") {
      const w = await api("wishlist.php");
      if (w.ok) write(KEYS.wishlist, w.wishlist.map(Number));
      const r = await api("recent.php");
      if (r.ok) write(KEYS.recent, r.products.map(p => p.id));
    }
    updateWishlistBadges();
  }

  /* runs once on every page: load products, check the session is still valid */
  const ready = (async function () {
    await loadProducts();
    const me = await api("auth.php?action=me");
    if (me.ok && me.user) {
      write(KEYS.session, me.user);
      await refreshUserData();
    } else if (currentUser()) {
      // the browser thinks we are logged in but the server session is gone
      [KEYS.session, KEYS.wishlist, KEYS.recent, KEYS.orders].forEach(k => localStorage.removeItem(k));
      if (/\/(wholesaler|retailer)\//.test(location.pathname)) {
        goto("login");
      }
    }
    // the header was drawn before the server answered, draw it again
    renderSessionPill();
    updateCartBadges();
  })();

  /* ------------------------------------------------------------------ *
   *  9. QUICK VIEW MODAL (Amazon-style product preview)
   * ------------------------------------------------------------------ */
  function showQuickView(product) {
    trackView(product.id);
    let modal = document.getElementById("wrmsQuickView");
    if (!modal) {
      modal = document.createElement("div");
      modal.id = "wrmsQuickView";
      modal.className = "wrms-modal-overlay";
      document.body.appendChild(modal);
      modal.addEventListener("click", e => {
        if (e.target === modal) closeQuickView();
      });
    }
    const wished = isWished(product.id);
    const outOfStock = product.stock === 0;
    modal.innerHTML = `
      <div class="wrms-modal">
        <button class="wrms-modal-close" aria-label="Close">✕</button>
        <div class="wrms-modal-thumb">${thumb(product)}</div>
        <div class="wrms-modal-body">
          <div class="wrms-modal-cat">${(product.catName || "").toUpperCase()}</div>
          <h3>${product.name}</h3>
          <div class="wrms-modal-rating">${renderStars(product.id)}</div>
          <div class="wrms-modal-price">${priceHtml(product)}</div>
          <div class="wrms-modal-stock ${outOfStock ? "out" : ""}">${outOfStock ? "Currently out of stock" : product.stock + " units available"}</div>
          <div class="wrms-modal-actions">
            <button class="wrms-btn-primary" id="wrmsModalAdd" ${outOfStock ? "disabled" : ""}>Add to Cart</button>
            <button class="wrms-btn-outline" id="wrmsModalWish"><span style="display:inline-flex;align-items:center;gap:6px">${heartIcon(wished, 16)} ${wished ? "Wishlisted" : "Add to Wishlist"}</span></button>
          </div>
        </div>
      </div>`;
    modal.classList.add("open");
    modal.querySelector(".wrms-modal-close").onclick = closeQuickView;
    const addBtn = modal.querySelector("#wrmsModalAdd");
    if (addBtn) {
      addBtn.onclick = () => {
        if (addToCart(product.id, 1)) toast(`Added "${product.name}" to your cart 🛒`, "cart");
        closeQuickView();
      };
    }
    modal.querySelector("#wrmsModalWish").onclick = async e => {
      const btn = e.currentTarget;
      const added = await toggleWishlist(product.id);
      if (added === null) return;
      btn.innerHTML = `<span style="display:inline-flex;align-items:center;gap:6px">${heartIcon(added, 16)} ${added ? "Wishlisted" : "Add to Wishlist"}</span>`;
    };
  }
  function closeQuickView() {
    const modal = document.getElementById("wrmsQuickView");
    if (modal) modal.classList.remove("open");
  }

  /* ------------------------------------------------------------------ *
   *  9b. IMAGE VIEWER (click a product photo to see it big, like Daraz / Amazon)
   *      click the photo again (or the + button) to zoom to full size,
   *      move the mouse / drag to look around, Esc or click outside to close
   * ------------------------------------------------------------------ */
  function showImageViewer(src, name) {
    closeImageViewer();
    const ov = document.createElement("div");
    ov.id = "wrmsImageViewer";
    ov.innerHTML = `
      <div class="wrms-iv-bar">
        <span class="wrms-iv-title"></span>
        <button class="wrms-iv-btn" data-act="zoom" title="Zoom in / out" aria-label="Zoom">＋</button>
        <button class="wrms-iv-btn" data-act="close" title="Close (Esc)" aria-label="Close">✕</button>
      </div>
      <div class="wrms-iv-stage"><img alt=""></div>
      <div class="wrms-iv-hint">Click the image to zoom · Esc to close</div>`;
    ov.querySelector(".wrms-iv-title").textContent = name || "";
    const stage = ov.querySelector(".wrms-iv-stage");
    const img = stage.querySelector("img");
    img.alt = name || "Product image";
    img.src = src;
    document.body.appendChild(ov);
    document.body.style.overflow = "hidden";

    let zoomed = false;
    function setOrigin(e) {
      const r = img.getBoundingClientRect();
      const x = Math.min(100, Math.max(0, ((e.clientX - r.left) / r.width) * 100));
      const y = Math.min(100, Math.max(0, ((e.clientY - r.top) / r.height) * 100));
      img.style.transformOrigin = `${x}% ${y}%`;
    }
    function toggleZoom(e) {
      zoomed = !zoomed;
      img.classList.toggle("zoomed", zoomed);
      if (zoomed && e && e.clientX !== undefined) setOrigin(e);
      if (!zoomed) img.style.transformOrigin = "center center";
    }
    img.addEventListener("click", e => { e.stopPropagation(); toggleZoom(e); });
    stage.addEventListener("mousemove", e => { if (zoomed) setOrigin(e); });
    stage.addEventListener("click", e => { if (e.target === stage) closeImageViewer(); });
    ov.addEventListener("click", e => {
      const act = e.target.dataset && e.target.dataset.act;
      if (act === "close") closeImageViewer();
      if (act === "zoom") toggleZoom({ clientX: window.innerWidth / 2, clientY: window.innerHeight / 2 });
      if (e.target === ov) closeImageViewer();
    });
    requestAnimationFrame(() => ov.classList.add("open"));
  }
  function closeImageViewer() {
    const ov = document.getElementById("wrmsImageViewer");
    if (ov) { ov.remove(); document.body.style.overflow = ""; }
  }
  document.addEventListener("keydown", e => { if (e.key === "Escape") closeImageViewer(); });
  // capture phase: a click on any product photo opens the viewer instead of the card's own click action
  document.addEventListener("click", e => {
    const img = e.target.closest && e.target.closest("img.wrms-zoomable");
    if (!img || img.closest("#wrmsImageViewer")) return;
    e.preventDefault();
    e.stopPropagation();
    showImageViewer(img.dataset.full || img.src, img.dataset.name);
  }, true);

  /* ------------------------------------------------------------------ *
   * 10. GLOBAL UI: injected styles, mobile nav, scroll shadow,
   *     back-to-top, active-link highlight, data-goto wiring
   * ------------------------------------------------------------------ */
  function injectStyles() {
    if (document.getElementById("wrms-dynamic-styles")) return;
    const style = document.createElement("style");
    style.id = "wrms-dynamic-styles";
    style.textContent = `
      .wrms-toast-container{position:fixed;top:18px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:10px;pointer-events:none;}
      .wrms-toast{background:#fff;color:var(--text-dark,#0f1b3d);border-left:4px solid var(--blue,#2563eb);
        box-shadow:0 8px 24px rgba(0,0,0,0.15);border-radius:8px;padding:12px 16px;min-width:240px;max-width:340px;
        display:flex;align-items:center;gap:10px;font-size:14px;font-family:'Segoe UI',Arial,sans-serif;
        transform:translateX(120%);opacity:0;transition:transform .3s ease,opacity .3s ease;}
      .wrms-toast.show{transform:translateX(0);opacity:1;}
      .wrms-toast-success{border-left-color:var(--green,#16a34a);}
      .wrms-toast-error{border-left-color:#dc2626;}
      .wrms-toast-cart{border-left-color:var(--orange,#f59e0b);}
      .wrms-toast-icon{font-size:16px;}

      .wrms-back-top{position:fixed;bottom:24px;right:24px;width:46px;height:46px;border-radius:50%;
        background:var(--navy,#0b1f4b);color:#fff;border:none;font-size:18px;cursor:pointer;z-index:9998;
        box-shadow:0 6px 16px rgba(0,0,0,0.25);opacity:0;pointer-events:none;transition:opacity .25s ease, transform .25s ease;}
      .wrms-back-top.show{opacity:1;pointer-events:auto;}
      .wrms-back-top:hover{transform:translateY(-3px);}

      header.wrms-scrolled{box-shadow:0 4px 14px rgba(0,0,0,0.25);}

      .wrms-hamburger{display:none;background:transparent;border:1px solid rgba(255,255,255,0.6);color:#fff;
        border-radius:6px;padding:6px 10px;font-size:16px;cursor:pointer;}
      @media (max-width:900px){
        .wrms-hamburger{display:inline-flex;}
        nav ul{position:absolute;top:100%;left:0;right:0;background:var(--navy,#0b1f4b);flex-direction:column;
          align-items:flex-start;padding:10px 24px;gap:14px;display:none;z-index:50;}
        nav ul.wrms-nav-open{display:flex;}
        header{position:relative;flex-wrap:wrap;}
      }
      nav ul li a.wrms-active{text-decoration:underline;opacity:1;}

      .wrms-wishlist-heart{position:absolute;top:10px;right:10px;background:#fff;border:1px solid var(--border,#e5e9f2);
        border-radius:50%;width:32px;height:32px;display:flex;align-items:center;justify-content:center;padding:0;
        cursor:pointer;font-size:15px;box-shadow:0 2px 6px rgba(0,0,0,0.08);z-index:2;transition:transform .15s ease;}
      .wrms-wishlist-heart:hover{transform:scale(1.12);}
      .wrms-wishlist-heart.active{color:#e11d48;}

      .wrms-stars{color:#f59e0b;letter-spacing:1px;font-size:13px;}
      .wrms-rating-num{font-size:12px;color:var(--text-gray,#5b6478);font-weight:600;margin-left:2px;}
      .wrms-review-count{font-size:12px;color:var(--text-gray,#5b6478);margin-left:2px;}
      .wrms-rating-row{display:flex;align-items:center;gap:2px;margin:4px 0;}

      .wrms-modal-overlay{position:fixed;inset:0;background:rgba(10,15,30,0.55);display:flex;align-items:center;
        justify-content:center;z-index:9997;opacity:0;pointer-events:none;transition:opacity .2s ease;padding:20px;}
      .wrms-modal-overlay.open{opacity:1;pointer-events:auto;}
      .wrms-modal{background:#fff;border-radius:14px;max-width:640px;width:100%;display:flex;gap:20px;
        padding:28px;position:relative;box-shadow:0 20px 60px rgba(0,0,0,0.3);}
      .wrms-modal-close{position:absolute;top:12px;right:14px;background:none;border:none;font-size:18px;cursor:pointer;color:var(--text-gray,#5b6478);}
      .wrms-modal-thumb{font-size:64px;background:var(--bg-light,#eef4ff);border-radius:12px;width:240px;height:240px;
        display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden;}
      .wrms-modal-body{flex:1;}
      .wrms-modal-cat{font-size:11px;font-weight:700;color:var(--blue,#2563eb);letter-spacing:0.5px;margin-bottom:4px;}
      .wrms-modal-body h3{font-size:19px;margin-bottom:8px;}
      .wrms-modal-price{font-size:22px;font-weight:700;color:var(--navy,#0b1f4b);margin:8px 0;}
      .wrms-modal-stock{font-size:13px;color:var(--green,#16a34a);margin-bottom:16px;}
      .wrms-modal-stock.out{color:#dc2626;}
      .wrms-modal-actions{display:flex;gap:10px;flex-wrap:wrap;}
      .wrms-btn-primary{background:var(--navy,#0b1f4b);color:#fff;border:none;padding:10px 18px;border-radius:6px;
        font-weight:600;cursor:pointer;}
      .wrms-btn-primary:disabled{opacity:0.5;cursor:not-allowed;}
      .wrms-btn-outline{background:#fff;border:1px solid var(--border,#e5e9f2);padding:10px 18px;border-radius:6px;
        font-weight:600;cursor:pointer;}
      @media (max-width:560px){.wrms-modal{flex-direction:column;max-height:92vh;overflow:auto;}.wrms-modal-thumb{width:100%;height:260px;}}

      #wrmsImageViewer{position:fixed;inset:0;z-index:10000;background:rgba(8,12,24,0.92);display:flex;flex-direction:column;
        opacity:0;transition:opacity .18s ease;}
      #wrmsImageViewer.open{opacity:1;}
      .wrms-iv-bar{display:flex;align-items:center;gap:10px;padding:12px 16px;color:#fff;}
      .wrms-iv-title{flex:1;font-weight:600;font-size:15px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
      .wrms-iv-btn{background:rgba(255,255,255,0.12);border:none;color:#fff;width:38px;height:38px;border-radius:50%;
        font-size:18px;cursor:pointer;}
      .wrms-iv-btn:hover{background:rgba(255,255,255,0.25);}
      .wrms-iv-stage{flex:1;min-height:0;display:flex;align-items:center;justify-content:center;overflow:hidden;padding:0 16px 16px;}
      .wrms-iv-stage img{max-width:100%;max-height:100%;object-fit:contain;cursor:zoom-in;background:#fff;border-radius:6px;
        transition:transform .2s ease;user-select:none;-webkit-user-drag:none;}
      .wrms-iv-stage img.zoomed{transform:scale(2.5);cursor:zoom-out;}
      .wrms-iv-hint{text-align:center;color:rgba(255,255,255,0.6);font-size:12px;padding-bottom:10px;}

      .wrms-session-pill{display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-size:13px;color:#fff;}
      .wrms-session-pill a{color:#fff;text-decoration:underline;}
      .wrms-session-pill button{background:transparent;border:1px solid rgba(255,255,255,0.6);color:#fff;
        border-radius:6px;padding:6px 12px;font-size:12px;cursor:pointer;}
    `;
    document.head.appendChild(style);
  }

  function setupHamburger() {
    const header = document.querySelector("header");
    const nav = header ? header.querySelector("nav ul") : null;
    if (!header || !nav) return;
    let btn = header.querySelector(".wrms-hamburger");
    if (!btn) {
      btn = document.createElement("button");
      btn.className = "wrms-hamburger";
      btn.innerHTML = "☰";
      btn.setAttribute("aria-label", "Toggle menu");
      const navActions = header.querySelector(".nav-actions");
      header.insertBefore(btn, navActions || null);
    }
    btn.addEventListener("click", () => {
      nav.classList.toggle("wrms-nav-open");
      btn.innerHTML = nav.classList.contains("wrms-nav-open") ? "✕" : "☰";
    });
    // close the menu after choosing a link (needed for links within the same page)
    nav.addEventListener("click", e => {
      if (!e.target.closest("a")) return;
      nav.classList.remove("wrms-nav-open");
      btn.innerHTML = "☰";
    });
  }

  /* phones show each table row as a card, so every cell needs its column name.
     Rows are redrawn from the server, so watch for changes. */
  function labelTableCells() {
    document.querySelectorAll("table.admin-table").forEach(table => {
      const names = Array.from(table.querySelectorAll("thead th"), th => th.textContent.trim());
      const body = table.tBodies[0];
      if (!body) return;
      const label = () => Array.from(body.rows).forEach(row => {
        if (row.cells.length !== names.length) return;   // "no orders yet" rows
        Array.from(row.cells).forEach((cell, i) => (cell.dataset.label = names[i]));
      });
      label();
      new MutationObserver(label).observe(body, { childList: true });
    });
  }

  function setupScrollEffects() {
    const header = document.querySelector("header");
    let backTop = document.querySelector(".wrms-back-top");
    if (!backTop) {
      backTop = document.createElement("button");
      backTop.className = "wrms-back-top";
      backTop.innerHTML = "↑";
      backTop.title = "Back to top";
      document.body.appendChild(backTop);
      backTop.addEventListener("click", () => window.scrollTo({ top: 0, behavior: "smooth" }));
    }
    window.addEventListener("scroll", () => {
      const y = window.scrollY;
      if (header) header.classList.toggle("wrms-scrolled", y > 10);
      backTop.classList.toggle("show", y > 400);
    });
  }

  function highlightActiveNav() {
    const file = location.pathname.split("/").pop() || "index.html";
    document.querySelectorAll("nav ul li a").forEach(a => {
      const href = (a.getAttribute("href") || "").split("/").pop();
      if (href && href === file) a.classList.add("wrms-active");
    });
  }

  function wireDataGoto() {
    document.querySelectorAll("[data-goto]").forEach(el => {
      el.addEventListener("click", () => goto(el.getAttribute("data-goto")));
    });
  }

  function renderSessionPill() {
    const holder = document.querySelector("[data-session-slot]");
    if (!holder) return;
    const user = currentUser();
    // Login / Register buttons only make sense when nobody is logged in
    document.querySelectorAll('[data-goto="login"], [data-goto="register"], #navLoginBtn, #navRegisterBtn')
      .forEach(btn => (btn.style.display = user ? "none" : ""));

    if (!user) { holder.innerHTML = ""; return; }
    const first = user.name.split(" ")[0].replace(/[<>&"]/g, "");
    holder.innerHTML = `<div class="wrms-session-pill">👋 ${first} <span style="opacity:.7">(${user.role})</span>
      <a href="${ROOT}change-password.html">Change password</a>
      <button id="wrmsLogoutBtn">Logout</button></div>`;
    document.getElementById("wrmsLogoutBtn").addEventListener("click", logout);
  }

  /* ------------------------------------------------------------------ *
   * 11. INIT — runs on every page automatically
   * ------------------------------------------------------------------ */
  function init() {
    injectStyles();
    updateCartBadges();
    updateWishlistBadges();
    setupHamburger();
    labelTableCells();
    setupScrollEffects();
    highlightActiveNav();
    wireDataGoto();
    renderSessionPill();

    // Escape key closes quick-view modal
    document.addEventListener("keydown", e => {
      if (e.key === "Escape") closeQuickView();
    });
  }

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", init);
  } else {
    init();
  }

  /* ------------------------------------------------------------------ *
   *  Public API
   * ------------------------------------------------------------------ */
  return {
    PATHS,
    goto,
    PRODUCTS,
    getProduct,
    renderStars,
    ratingFor,
    toast,
    getCart,
    cartCount,
    addToCart,
    updateCartBadges,
    getWishlist,
    isWished,
    toggleWishlist,
    heartIcon,
    refreshWishlist,
    updateWishlistBadges,
    trackView,
    getRecentlyViewed,
    api,
    thumb,
    money,
    unitPrice,
    unitSaved,
    hasDiscount,
    priceHtml,
    ready,
    loadProducts,
    registerUser,
    loginUser,
    currentUser,
    logout,
    requireRole,
    getOrders,
    fetchOrders,
    placeOrder,
    updateOrderStatus,
    invoiceUrl,
    showQuickView,
    closeQuickView,
    showImageViewer,
    closeImageViewer
  };
})();

// a top level const is not a property of window, but the pages check "window.WRMS"
// (hearts, wishlist button, ...), so expose it explicitly
window.WRMS = WRMS;
