/**
 * Port of bni-ai-saas voice-agent-client.ts — vanilla JS for Voice Hub LIFF.
 */
(function (global) {
  const REALTIME_URL = "wss://api.x.ai/v1/realtime?model=grok-voice-latest";

  /**
   * @param {(name:string, args:unknown)=>unknown} tool
   * @param {{
   *   sessionUrl?: string,
   *   nonce?: string,
   *   onStatus?: (status:string)=>void,
   *   onAudio?: (delta:string)=>void,
   *   onInterrupt?: ()=>void,
   *   fetchImpl?: typeof fetch,
   * }} options
   */
  async function connectVoiceSession(tool, options) {
    options = options || {};
    const fetchImpl = options.fetchImpl || fetch;
    const schema = global.VoiceHubProductSchema;
    let isClosed = false;
    let activeSocket = null;
    let isSessionReady = false;
    const handledCallIds = new Set();
    let reconnectTimer = null;
    let abortController = null;

    async function fetchTicket() {
      abortController = new AbortController();
      try {
        const res = await fetchImpl(options.sessionUrl || "/wp-json/voice-hub/v1/session", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "X-WP-Nonce": options.nonce || "",
          },
          signal: abortController.signal,
        });
        if (!res.ok) {
          const body = await res.json().catch(function () {
            return {};
          });
          const err = new Error(body.code || "session_failed");
          err.code = body.code || "session_failed";
          err.body = body;
          throw err;
        }
        return await res.json();
      } finally {
        abortController = null;
      }
    }

    function handleMessage(socket, dataStr) {
      if (isClosed || socket !== activeSocket) return;
      let event;
      try {
        event = JSON.parse(dataStr);
      } catch (e) {
        return;
      }

      if (event.type === "session.updated") {
        isSessionReady = true;
        options.onStatus && options.onStatus("ready");
        return;
      }

      if (!isSessionReady) return;

      if (event.type === "response.audio.delta") {
        if (typeof event.delta === "string" && options.onAudio) {
          options.onAudio(event.delta);
        }
        return;
      }

      if (event.type === "input_audio_buffer.speech_started") {
        options.onInterrupt && options.onInterrupt();
        return;
      }

      if (event.type === "response.function_call_arguments.done") {
        const callId = event.call_id;
        if (!callId || handledCallIds.has(callId)) return;
        handledCallIds.add(callId);

        let parsedArgs;
        let parseSuccess = true;
        try {
          parsedArgs = JSON.parse(event.arguments);
        } catch (e) {
          parseSuccess = false;
        }

        if (!parseSuccess) {
          try {
            socket.send(
              JSON.stringify({
                type: "conversation.item.create",
                item: {
                  type: "function_call_output",
                  call_id: callId,
                  output: JSON.stringify({ success: false, message: "無效的參數格式" }),
                },
              })
            );
            socket.send(JSON.stringify({ type: "response.create" }));
          } catch (e) {
            // ignore
          }
          return;
        }

        Promise.resolve()
          .then(function () {
            return tool(event.name, parsedArgs);
          })
          .then(function (result) {
            if (isClosed || socket !== activeSocket) return;
            try {
              socket.send(
                JSON.stringify({
                  type: "conversation.item.create",
                  item: {
                    type: "function_call_output",
                    call_id: callId,
                    output: JSON.stringify(result || { success: true }),
                  },
                })
              );
              socket.send(JSON.stringify({ type: "response.create" }));
            } catch (e) {
              // ignore
            }
          })
          .catch(function (err) {
            if (isClosed || socket !== activeSocket) return;
            try {
              socket.send(
                JSON.stringify({
                  type: "conversation.item.create",
                  item: {
                    type: "function_call_output",
                    call_id: callId,
                    output: JSON.stringify({
                      success: false,
                      message: String((err && err.message) || err),
                    }),
                  },
                })
              );
              socket.send(JSON.stringify({ type: "response.create" }));
            } catch (e) {
              // ignore
            }
          });
      }
    }

    function setupSocket(ticket) {
      if (isClosed) return;
      isSessionReady = false;
      const socket = new WebSocket(REALTIME_URL, ["xai-client-secret." + ticket.clientSecret]);
      activeSocket = socket;

      socket.onopen = function () {
        if (isClosed || socket !== activeSocket) {
          socket.close();
          return;
        }
        socket.send(
          JSON.stringify({
            type: "session.update",
            session: {
              voice: "eve",
              instructions: schema.voiceProductInstructions(),
              turn_detection: { type: "server_vad" },
              tools: schema.VOICE_TOOLS,
            },
          })
        );
      };

      socket.onmessage = function (e) {
        handleMessage(socket, e.data);
      };

      socket.onclose = function () {
        if (isClosed || socket !== activeSocket) return;
        options.onStatus && options.onStatus("reconnecting");
        reconnectTimer = setTimeout(async function () {
          if (isClosed) return;
          try {
            const newTicket = await fetchTicket();
            if (isClosed || !newTicket) return;
            setupSocket(newTicket);
          } catch (e) {
            options.onStatus && options.onStatus("session_failed");
          }
        }, 1000);
      };
    }

    try {
      const initialTicket = await fetchTicket();
      if (initialTicket && !isClosed) {
        setupSocket(initialTicket);
      }
    } catch (err) {
      options.onStatus && options.onStatus(err.code || "session_failed");
      throw err;
    }

    return {
      disconnect: function () {
        isClosed = true;
        if (reconnectTimer) {
          clearTimeout(reconnectTimer);
          reconnectTimer = null;
        }
        if (abortController) {
          abortController.abort();
          abortController = null;
        }
        if (activeSocket) {
          const s = activeSocket;
          activeSocket = null;
          try {
            s.close();
          } catch (e) {
            // ignore
          }
        }
      },
      sendAudio: function (audio) {
        if (isClosed || !activeSocket || !isSessionReady) return;
        if (activeSocket.readyState === 1) {
          try {
            activeSocket.send(
              JSON.stringify({
                type: "input_audio_buffer.append",
                audio: audio,
              })
            );
          } catch (e) {
            // ignore
          }
        }
      },
    };
  }

  global.VoiceHubClient = {
    REALTIME_URL: REALTIME_URL,
    connectVoiceSession: connectVoiceSession,
  };
})(typeof window !== "undefined" ? window : globalThis);
