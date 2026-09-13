/**
 * xAI tool schema for simple (non-variation) product capture.
 * MVP intentionally has no variation-capture path.
 */
(function (global) {
  const SUBMIT_PRODUCT_TOOL = {
    type: "function",
    name: "submit_product",
    description:
      "整理使用者口述的單一商品（非多樣式）名稱、價格、數量，進入網頁人工確認，不是直接上架。",
    parameters: {
      type: "object",
      additionalProperties: false,
      properties: {
        name: { type: "string", description: "商品名稱" },
        price: { type: "number", description: "售價（正數，單位依站點幣別）" },
        quantity: {
          type: "number",
          description: "庫存數量；未提到可省略",
        },
      },
      required: ["name", "price"],
    },
  };

  function voiceProductInstructions() {
    return [
      "你是商品語音上架助理。一律使用繁體中文，語氣簡短。",
      "只收集單一商品（simple）：名稱 name、價格 price、可選數量 quantity。",
      "不要收集顏色/尺寸等多樣式；若使用者提到多個樣式，請說明目前只支援單一商品，請改用文字上架流程。",
      "欄位齊全後呼叫 submit_product。結尾只能說資料已整理好、請在網頁確認，不能說已上架。",
    ].join("\n");
  }

  global.VoiceHubProductSchema = {
    SUBMIT_PRODUCT_TOOL,
    VOICE_TOOLS: [SUBMIT_PRODUCT_TOOL],
    voiceProductInstructions,
  };
})(typeof window !== "undefined" ? window : globalThis);
