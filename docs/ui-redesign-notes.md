# AngResham — UI Redesign Notes (from user mockups)

Source: user-provided design mockups (mobile-first). Goal: rebuild the real site UI to match these designs exactly.
Theme: cream/soft-pink background, maroon primary, gold accents, Cormorant Garamond (display) + Jost (body).
Status: **COLLECTING MOCKUPS — do not start building until user says "start work".**

Photo strategy: user will send real photos first, then say "start work".

---

## Global header (two variants)

**A. Home / Details variant (centered logo):**
- Left: ☰ hamburger (home) OR ‹ back arrow (details)
- Center: gold lotus icon + "AngResham" (Cormorant, maroon, "Resham" lighter) + "WEAVING ELEGANCE" tagline (small, letter-spaced, under logo)
- Right: 🔍 search · ❤️ wishlist (badge 3) · 🛍️ cart (badge 2)
- Thin gold hairline under header.

**B. Listing variant (left title):**
- Left: ‹ back arrow + page title "All Sarees" (Cormorant, maroon)
- Right: 🔍 · ❤️(3) · 🛍️(2)

---

## Page 1 — Home
- Under header: full-width **search bar** "Search for sarees..." with search icon (rounded, cream field, gold border).
- **Hero:** full-width saree-model photo, left overlay: small ornament, "Grace in Every Drape" (large maroon serif, italic emphasis), subtitle "Handpicked sarees that celebrate tradition, elegance & you.", "Shop Now ›" maroon button; slider dots bottom-center (~4 dots).
- **Shop by Category:** centered heading with side rules; horizontal rail of **round photo circles** with labels: Silk Sarees, Cotton Sarees, Banarasi Sarees, Wedding Sarees, Party Wear, Daily Wear.
- **New Arrivals:** heading + "View All ›"; 2-col product cards.
- **Best Sellers:** same as New Arrivals.
- **Offer banner:** maroon gradient + gold floral corners + model photo right; "LIMITED TIME OFFER" (gold), "Flat 20% OFF" (white large), "On Orders Above ₹2999", "Use Code: ANG20" (bordered pill), "*T&C Apply".
- **Trust strip:** 4 items — Free Shipping (Orders Above ₹999), Premium Quality (100% Original), Easy Returns (Hassle Free), Secure Payments (100% Safe & Secure), each with line icon.
- Floating **WhatsApp** button bottom-right + hint bubble "Hello AngResham, I need help with saree shopping."

## Page 2 — Product Listing ("All Sarees")
- Header variant B (back + "All Sarees").
- **Filter row** (scrollable chips, icon + label + current value "All"): Category · Fabric · Color · Occasion · Price.
- **Sort bar:** "SORT BY" + pills: Latest (active/maroon) · Price: Low to High · Price: High to Low · Best Selling.
- **2-col product cards:**
  - image; % OFF badge top-left (maroon); wishlist heart top-right (some filled).
  - name; old price (strikethrough) + new price (maroon).
  - **stock label:** green "In Stock", pink "Low Stock (2 left)", gray "Out of Stock".
  - bottom row: small square heart button + wide "Add to Cart" (maroon w/ bag). Out-of-stock → disabled gray button.
- **Empty state:** gold lotus, "No sarees found." / "Try another filter.", "Clear All Filters" maroon button w/ refresh icon, floral corner ornaments.

## Page 3 — Product Details
- Header variant A but left = ‹ back arrow.
- **Gallery:** large image; "-25%" badge top-left; wishlist heart (white circle) top-right; image counter "1/6" bottom-right; thumbnail row (5 thumbs + › scroll), active thumb has maroon border.
- **Info block:**
  - Title "Soft Banarasi Silk Saree"; rating "4.7 ⭐ (128 reviews)".
  - MRP ₹6,999 (strike); Price ₹5,249 (maroon large); You Save ₹1,750 (25% OFF) green.
  - Stock: green dot "In Stock" + "Only 5 left" right-aligned.
  - Attribute list w/ line icons: Fabric, Color, Saree Length, Blouse Piece, Occasion, Care.
- **Check Delivery box:** truck icon + heading; pincode input + "Check Delivery" maroon button; success green box "Delivery available / We deliver to this location".
- **Action buttons row:** Add to Wishlist (outline) · Add to Cart (maroon) · Buy Now (gold/amber, lightning) · Ask on WhatsApp (green).
- **Trust icons row (5):** Secure Payment, COD Available, Shiprocket Tracking, Easy Returns, Quality Checked (icon + 2-line label).
- **Product Description box:** heading + paragraph + "Read More ⌄".
- **Similar Products:** heading + "View All"; horizontal 4 cards (badge, heart, image, name, new+old price).
- **Sticky bottom bar:** ₹5,249 "Inclusive of all taxes" (left) + "Buy Now" maroon button (right).

## Page 4 — Search
- Header variant A (back + centered logo), right side only wishlist(3) + cart(2) (no search icon on this page).
- **Search field:** large input "Search for sarees, color, fabric, occasion..." + "Search" maroon button.
- **Recent Searches:** clock icon + heading + "Clear All"; removable chips each with × (Pink Saree, Banarasi Silk Saree, Wedding Saree, Cotton Saree, Saree under 2000).
- **Popular Searches:** 🔥 icon + heading; chips w/ search icon (Pink Saree, Silk Saree, Wedding Saree, Banarasi Saree, Saree under 2000, Red Saree, Green Saree, Party Wear Saree).
- **Results header:** "Showing results for '<query>'" + "<n> Products Found" + "Filter" button (icon).
- **2-col cards** (search variant): image, % OFF badge, wishlist heart top-right, name, new price + old price, "In Stock" green badge, and a **full-width ghost "Add to Cart"** row at card bottom (cart icon, divider above).
- **Empty state:** magnifier + floral sprig, "No sarees found for your search.", "Try Different Keywords" maroon button.

---

## GLOBAL — Bottom Navigation Bar (mobile)
Fixed bottom tab bar on main storefront pages: **Home · Categories · Wishlist(badge 3) · Cart(badge 2) · Profile**. Line icons, maroon active state, count badges on Wishlist & Cart. (Shown on Search page mockup; apply site-wide on storefront.)
- NOTE / discrepancy: Order Tracking mockup shows the 4th slot as **Orders** (badge 1) instead of Cart. Resolve at build time — keep ONE consistent 5-tab bar (Home · Categories · Wishlist · Cart · Profile) and just highlight the active tab; treat "Orders" swap as a mockup inconsistency unless user says otherwise.

## Page 5 — Wishlist ("My Wishlist")
- Header variant A (back + centered logo), right side only cart(2).
- **Title block:** heart icon + "My Wishlist" + heart badge with count (6); subtitle "Sarees you love and saved"; "Select" outline button (right) for multi-select mode.
- **2-col cards:** image, % OFF badge top-left, filled wishlist heart (white circle) top-right; name; new price + old price; **trash/remove icon**; full-width ghost "Add to Cart" (outline maroon, bag icon).
- **Empty state:** pink heart + open-box illustration w/ sparkles & sprigs, "Your wishlist is empty", "Looks like you haven't added any sarees yet.", "Explore Sarees" maroon button.
- **Bottom nav** present; Wishlist tab active/highlighted.

## Page 6 — Cart ("My Cart")
- Header variant A (back + centered logo), right side cart(4).
- **Title:** bag icon + "My Cart" + count badge (4); subtitle "Review your items and proceed to checkout".
- **Cart item rows:** square image (left); name; "Color: X • Fabric: Y" meta; stock (green check "In Stock" OR amber ⚠ "Only 1 item(s) left in stock"); price = new (maroon) + old (strike) + (X% OFF); **qty stepper − [n] +** (bordered); trash/remove icon (right).
- **Price Summary box:** tag icon + "PRICE SUMMARY"; Subtotal (n items) …; Discount −₹… (green); Shipping Charge ₹…; divider; **Total Amount** ₹… (bold maroon); green savings pill "🛡 Yay! You are saving ₹… on this order".
- **Actions:** "← Continue Shopping" (outline) + "Proceed to Checkout →" (maroon).
- **Trust line:** 🔒 Secure Payment | Easy Returns | 100% Authentic.
- **Bottom nav** present; Cart tab active.

## Page 7 — Checkout
- Header variant A (back + centered logo), right side "🔒 Secure Checkout".
- **Stepper:** 1 Address (active) — 2 Payment — 3 Review — 4 Place Order (numbered circles + connectors).
- **Layout:** two-column on tablet/desktop (left = form, right = summary); **stack to single column on phones**.
- **Left / Customer Details:** Full Name, Phone Number*, Email Address, Full Address* (textarea), City*, State* (select) + Pincode* (row); "🛡 Your data is safe and secure with us". Each field has a leading line icon.
- **Left / Payment Method:** Razorpay radio (selected) + green "Recommended" tag + "Pay securely using UPI, Card, Net Banking" + VISA/MC/UPI logos; COD radio + "Pay in cash when your order is delivered"; trust icons (100% Secure Payments · Easy Returns & Refunds · Quality Checked Products); pink "Safe & Secure Checkout" note.
- **Right / Order Summary:** cart icon + "Order Summary" + "n Items" tag; item rows (image, name, "Qty: n" pill, price); Subtotal / Shipping Charge / Discount (green) / **Total Amount** (maroon) + "Inclusive of all taxes"; green "🚚 Free shipping on orders above ₹1999".
- **Right / Promo Code:** "Have a Promo Code?" + input + "Apply" maroon button.
- **Right / Why shop with AngResham?:** Secure Payments, Easy 7 Day Returns, COD Available, Quality Checked Products, Shiprocket Delivery & Tracking.
- **Sticky bottom bar:** Total Payable ₹… + "View price details ⌄" (left); "🔒 Place Order" maroon button (right); "By placing this order, you agree to our Terms & Conditions".
- **Footer trust:** "Trusted by 10,000+ happy customers / We ensure safe delivery and premium quality".

## Page 8 — Order Tracking ("Track Your Order")
- Header variant A (back + centered logo), right side cart(2).
- **Title:** map-pin icon + "Track Your Order"; subtitle "Enter your Order ID or Phone Number to track your order status".
- **Track input:** "Enter Order ID or Phone Number" + "🔍 Track Order" maroon button; hint "Example: AR123456 or 9876543210 ⓘ".
- **Order Details box:** header "Order Details" + green "✓ Delivered" status pill. Three columns:
  - Left: Order ID (AR1245789) + copy icon; Order Date (📅 15 May 2024, 10:30 AM); Customer Name (Priya Sharma); Phone Number (9876543210).
  - Middle: item rows (thumb, name, ₹price × qty); "View All Items (3) ⌄" button.
  - Right: Payment Status (green "Paid" pill); Order Status (green "Delivered"); Shipment Status (green "Delivered"); Total Amount ₹21,648 (maroon) + "(Inclusive of all taxes)".
- **Shipment Information box:** truck icon + heading; Courier Partner (Delhivery); AWB Number (1234567890123 + copy); Tracking Link ("Track on Delhivery ↗", maroon underlined).
- **Order Tracking timeline:** heading + "Last Updated: … ⟳". Vertical timeline with circular icons + colored connector (maroon done → green at delivered). Steps each: icon, bold title, description, timestamp (right), green ✓:
  1. Order Placed — "…placed successfully"
  2. Order Confirmed — "…confirmed"
  3. Packed — "…packed"
  4. Pickup Scheduled — "Pickup scheduled by courier partner"
  5. Shipped — "…on the way"
  6. In Transit — "…in transit"
  7. Out for Delivery — "…out for delivery"
  8. Delivered (green) — "…delivered. Thank you!"
- **Need Help? banner:** support illustration + "Need Help? / Our support team is here to assist you" + green "Chat on WhatsApp" button.
- **Bottom nav** present; Orders tab active.

## GLOBAL — Header variant C (Account app-bar)
Account pages (Profile, My Orders) use a **solid maroon top app-bar**: ☰ hamburger (left, opens nav drawer) · "AngResham" centered (Cormorant, cream) · 🔔 notification bell with red dot (right). Different from storefront's cream centered-logo header.

## Page 9 — Login ("Welcome Back")
- **Decorative header:** soft cream/pink with cherry-blossom + pink saree fabric imagery; "AngResham" logo + "Elegance Woven with Tradition" tagline.
- "Welcome Back" heading + "Login to continue to AngResham".
- **Form card:** "Mobile Number *" → country selector (🇮🇳 +91 ▾) + phone input; "Email (Optional)" + input (mail icon); **"Send OTP"** maroon button; "OR" divider; **"Continue with Google"** white button (Google logo); "By continuing, you agree to our Terms & Conditions and Privacy Policy".
- "🛡 Your data is safe and secure with us".
- NOTE: mockup adds Google sign-in + optional email vs current OTP-placeholder login. Wire Google as optional/stub unless credentials provided; keep existing OTP demo flow working.

## Page 10 — Profile
- Header variant C (maroon app-bar).
- **Profile header:** avatar circle; "Neha Sharma" (bold); 📞 +91 98765 43210; ✉️ neha.sharma@email.com.
- **My Account card (rows with chevrons):** 📍 Saved Addresses · ❤️ Wishlist · 🛒 My Cart (badge) · 📦 My Orders.
- **Settings card:** ⚙️ Account Settings · 🚪 Logout (red).
- Bottom nav present; Profile tab active.

## Page 11 — My Orders
- Header variant C (maroon app-bar).
- "My Orders" heading.
- **Order cards:** product thumb (left); "Order ID: #AR10245" (maroon) + price (right) + payment pill ("Paid" green / "COD" amber); product name; "Size: … | Color: …"; row of "Order Status [pill]" + "Shipment Status [pill]" (Delivered=green, Shipped/In Transit=blue, Confirmed=amber, Processing=gray); "Ordered on <date>"; "Track Order" maroon button (right).
- **Need help banner:** "Need Help with your order? / Chat with us on WhatsApp" + green WhatsApp button.
- Bottom nav present; Orders tab active.

---

## OPEN DECISIONS (resolve at build)
1. **Bottom nav tabs are inconsistent across mockups** (Wishlist vs Cart vs Orders swap in the 4th/5th slots). Standardize to ONE 5-tab bar site-wide: **Home · Categories · Wishlist · Cart · Profile** (Orders reachable from Profile + its own page). Highlight active tab per page.
2. **Two header systems:** storefront = cream centered-logo header + search/wishlist/cart; account = maroon app-bar + hamburger + bell. Keep both as designed (section-specific).
3. **Hamburger drawer:** account app-bar implies a slide-out nav drawer — build a simple drawer (categories + account links).

## ADMIN — desktop layout (sidebar shell)
Admin panel is **desktop-first** with a fixed **dark maroon gradient sidebar** + light content area. Existing project already has `admin/*` + `assets/css/admin.css` + `includes/admin-footer.php` — this is a restyle.

**Sidebar:** floral logo + "AngResham / Admin Panel"; nav (icon + label): Dashboard (active), Products, Add Product, Orders, Payments, Shipments, Customers, Banners, Settings; bottom = admin card (avatar, "Admin", email, ▾) + Logout.
**Top bar:** ☰ collapse · right: 🔔 bell (red dot) + 📅 date.
**Footer:** "© 2025 AngResham. All rights reserved." + "Made with ❤️ for AngResham."

## Page 12 — Admin Dashboard
- Greeting: "Welcome back, Admin!" + "Here's what's happening with your store today."
- **Stat cards row 1 (5):** Total Products (512) · Total Orders (2,348) · Pending Orders (156) · Paid Orders (1,652) · COD Orders (696) — each with icon + "View … →" link.
- **Stat cards row 2 (4):** Shipped Orders (1,284) · Delivered Orders (1,102) · Total Revenue (₹28,45,120) · Low Stock Products (24).
- **Recent Orders table:** cols = Order ID, Customer Name, Amount, Payment Status (Paid/COD pill), Shipment Status (Delivered/Shipped/In Transit/Pending pill), Action ("View" maroon btn); "View All Orders →".
- **Low Stock Alert panel (right):** rows (thumb, name, "Stock: n", "⚠ Low Stock" pill); "View All →".

## Page 13 — Admin Add Product
- Sidebar shell; "Add Product" active.
- Header: "Add New Product" + breadcrumb (Dashboard › Products › Add Product) + "← Back to Products" maroon btn.
- Optional success alert (green) "Product will be added successfully." with ×.
- **Two-column:**
  - **Left / Product Information card:** Product Name*, Category* (select), Fabric* (select), Color* (select), Occasion* (select), MRP (₹)*, Selling Price (₹)*, Discount (%)*, Stock Quantity*, Saree Length (m)*, Blouse Piece Included* (Yes/No radio), Return Available* (Yes/No radio), Product Status* (select), Description* (textarea 0/1000), Care Instructions (textarea 0/500); "Reset" (outline) + "Save Product" (maroon, save icon).
  - **Right / Product Images card:** dropzone "Click to upload or drag & drop / JPG, PNG, WEBP (Max 5MB each) / up to 10 images"; uploaded rows = radio (primary), thumb, filename, size, trash; first row "Primary Image" green tag; "+ Add More Images".
- Footer note: "ⓘ Fields marked with * are required."
- NOTE: field set aligns with Product Details attributes (fabric, color, occasion, length, blouse, care) — keep DB columns in sync.

## GLOBAL (admin) — Top bar right cluster
On inner admin pages the top-bar right shows 🔔 bell (badge count) + Admin avatar + name + ▾ dropdown. (Dashboard showed bell + date; keep bell everywhere, date optional on dashboard.)

## Page 14 — Admin Manage Products
- Sidebar shell; "Products" active.
- Header: "Manage Products" + breadcrumb + "+ Add New Product" maroon btn.
- **Filter bar:** search input (name/category/color/fabric) + "All Categories" + "All Colors" + "All Fabrics" selects + "Clear" (refresh) btn.
- **Status tabs w/ counts:** All Products (512, active) · Active (386) · Draft (48) · Out of Stock (24) · Low Stock (≤5) (18).
- **Bulk row:** "Bulk Actions" select + "Apply" maroon btn; right: "Sort by: Latest Added" select + sort icon.
- **Table:** select-all checkbox; cols = Product (thumb+name+SKU), Category, Color (dot+name), Fabric, Price (selling + MRP strike), Stock (colored number), Status (Active green / Low Stock amber / Out of Stock red pill), active **toggle switch** (green), Actions (👁 view · ✏️ edit · 🗑 delete).
- **Pagination:** "Showing 1 to 10 of 512 products" + « ‹ 1 2 3 … 52 › ».

## Page 15 — Admin Manage Orders
- Sidebar shell; "Orders" active.
- Header: "Manage Orders" + breadcrumb.
- **Filter bar:** search (Order ID/Customer/Phone) + "All Payment Status" + "All Order Status" + "All Shipment Status" selects + "Filter" btn.
- **Stat cards (6):** All Orders (1,248) · Pending (156) · Confirmed (342) · Shipped (318) · Delivered (396) · Cancelled (36).
- **Orders table:** cols = Order ID, Customer, Phone, Total Amount, Payment Method, Payment Status pill, Order Status pill, Shipment Status pill, Date, Action ("View Details" btn). Status pill palette: Paid/Delivered=green, Pending=amber, Shipped/In Transit/Confirmed=blue, Packed/Ready to Ship=amber/orange, Cancelled=red, Returned=green/gray.
- **Pagination:** "Showing 1 to 10 of 1,248 orders" + « ‹ 1 2 3 … 125 › ».
- **Order Details slide-over panel (right, × close):**
  - "Order ID: #AR10245" + status pill; "Placed on …".
  - Customer Information (name, phone, email).
  - Shipping Address (full).
  - Ordered Products table (Product+SKU/size/color, Qty, Price, Total).
  - Subtotal / Shipping Charge / Discount / **Total Amount**.
  - Payment Details (Method, Status pill, Razorpay Payment ID).
  - Shipment Details (Shiprocket Order ID, AWB Number, Courier Name, "Track Shipment ↗").
  - **Actions:** Update Order Status (maroon) · Create Shipment (purple) · Cancel Order (red outline) · Initiate Refund (amber outline) · Chat on WhatsApp (green).

## Page 16 — Admin Manage Payments
- Sidebar shell; "Payments" active. Header "Manage Payments" + breadcrumb.
- **Stat cards (6):** All Payments (1,248) · Paid (896) · Pending (136) · Failed (98) · Refunded (54) · COD (64).
- **Filter bar:** search (Order ID/Customer/Payment ID) + "All Payment Status" + "All Payment Methods" + "Select Date Range" (calendar) + "Filter" btn.
- **Action row:** "Showing … payments" + "Verify Selected" (outline) + "Initiate Refund" (maroon) + export icon.
- **Table:** select-all checkbox; cols = Order ID, Customer Name, Payment Method (Razorpay UPI/Card/Netbanking or COD pill), Razorpay Order ID, Razorpay Payment ID, Amount, Status pill (Paid green / Pending amber / Failed red / COD blue / Refunded purple), Payment Date, Actions (👁 view · ⟳ refresh · ₹ refund).
- Pagination.

## Page 17 — Admin Manage Shipments
- Sidebar shell; "Shipments" active. Header "Manage Shipments" + breadcrumb + "+ Create Shipment" maroon btn.
- **Stat cards (6):** Total Shipments (1,248) · Pickup Scheduled (156) · In Transit (342) · Out for Delivery (128) · Delivered (512) · RTO/Cancelled (110).
- **Filter bar:** search (Order ID/Customer/AWB) + "All Couriers" + "All Shipment Status" + date range + "Filter" btn.
- **Status tabs w/ counts:** All Shipments · Pickup Scheduled · Shipped · In Transit · Out for Delivery · Delivered · RTO · Cancelled.
- **Table:** cols = Order ID, Customer (name+phone), Courier Name (logo+name — Delhivery/Blue Dart/Shadowfax/Ekart/India Post/Xpressbees), AWB Number, Shipment Status pill, Pickup Status pill, Tracking URL (↗ icon), Created Date, Actions (⟳ refresh · 👁 view · 🕐 history · 🗑 delete).
- **Tracking Timeline popover** (from 🕐): vertical timeline, colored dots (delivered/out=green, in-transit/shipped=blue, pickup=amber), each step = title + timestamp + location; × close.
- Pagination.

---

## Pages still to receive
- (waiting for more mockups: cart, checkout, wishlist, search, profile/login, orders, etc.)
