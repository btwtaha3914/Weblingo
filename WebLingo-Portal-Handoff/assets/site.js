/* WebLingo website: sample page on the home page, password toggle on the sign-in page. */
(function () {
  "use strict";
  var TEXT = {
    en: { brand: "Harbour Bakery", menu: "Menu", visit: "Visit us", title: "Fresh bread, every morning", body: "We bake at five and open at seven. Come early for the warm loaves.", cta: "Order for tomorrow" },
    es: { brand: "Harbour Bakery", menu: "Menú", visit: "Visítanos", title: "Pan recién hecho, cada mañana", body: "Horneamos a las cinco y abrimos a las siete. Ven temprano y llévatelo caliente.", cta: "Pedir para mañana" },
    fr: { brand: "Harbour Bakery", menu: "Menu", visit: "Nous trouver", title: "Du pain frais, chaque matin", body: "Nous cuisons à cinq heures et ouvrons à sept. Venez tôt pour le pain encore chaud.", cta: "Commander pour demain" },
    ur: { brand: "Harbour Bakery", menu: "مینو", visit: "ہمارا پتہ", title: "ہر صبح تازہ روٹی", body: "ہم پانچ بجے روٹی پکاتے ہیں اور سات بجے دکان کھولتے ہیں۔ گرم روٹی کے لیے جلدی آئیں۔", cta: "کل کے لیے آرڈر کریں" },
    ar: { brand: "Harbour Bakery", menu: "القائمة", visit: "زورونا", title: "خبز طازج كل صباح", body: "نخبز في الخامسة ونفتح في السابعة. تعالوا مبكرًا لتأخذوا الخبز ساخنًا.", cta: "اطلب لصباح الغد" }
  };
  var page = document.getElementById("demoPage");
  if (page) {
    var buttons = document.querySelectorAll(".demo-langs button");
    buttons.forEach(function (button) {
      button.addEventListener("click", function () {
        var lang = button.getAttribute("data-lang");
        page.lang = lang;
        page.dir = lang === "ur" || lang === "ar" ? "rtl" : "ltr";
        page.classList.toggle("translated", lang !== "en");
        page.querySelectorAll("[data-t]").forEach(function (el) { el.textContent = TEXT[lang][el.getAttribute("data-t")]; });
        buttons.forEach(function (b) { b.setAttribute("aria-pressed", String(b === button)); });
      });
    });
  }
  var toggle = document.getElementById("showPassword");
  if (toggle) {
    var input = document.getElementById("password");
    toggle.hidden = false;
    toggle.addEventListener("click", function () {
      var show = input.type === "password";
      input.type = show ? "text" : "password";
      toggle.textContent = show ? "Hide" : "Show";
      toggle.setAttribute("aria-pressed", String(show));
    });
  }
})();
