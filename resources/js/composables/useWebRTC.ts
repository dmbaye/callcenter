import { computed, reactive } from 'vue';
import {
    Invitation,
    Inviter,
    SessionState,
    UserAgent,
    Registerer,
    RegistererState,
} from 'sip.js';

import type { AgentAvailability, CallStatus, SipCredentials } from '@/types';

export type EndedCall = {
    id: number;
    caller: string;
    name: string;
    direction: 'inbound' | 'outbound';
    startedAt: number;
    endedAt: number;
    duration: number;
};

const callState = reactive({
    registered: false,
    inCall: false,
    incomingCall: false,
    status: 'idle' as CallStatus,

    remoteNumber: '',
    remoteName: '',

    remoteStream: null as MediaStream | null,
    direction: 'inbound' as 'inbound' | 'outbound',
    startedAt: null as number | null,
    /**
     * Calls that ended and still wait for their outcome, oldest first. An
     * agent who takes another call before qualifying the previous one keeps
     * both: the next ended call queues behind instead of replacing it.
     */
    endedCalls: [] as EndedCall[],
    /** Why the last outgoing call did not go through (busy, offline…). */
    callFailure: null as { code: number; at: number } | null,
    /** The oldest call waiting for its outcome (endedCalls[0]). */
    lastEndedCall: null as EndedCall | null,

    session: null as any,
    incomingSession: null as Invitation | null,

    muted: false,
    onHold: false,
});

let userAgent: UserAgent | null = null;
let registerer: Registerer | null = null;
let currentCredentials: SipCredentials | null = null;

const availability = computed<AgentAvailability>(() => {
    if (!callState.registered) {
        return 'offline';
    }

    if (callState.incomingCall) {
        return 'ringing';
    }

    if (callState.inCall) {
        return 'busy';
    }

    return 'available';
});

const sanitizeDomain = (rawDomain?: string): string => {
    if (!rawDomain) {
        return 'asterisk.local';
    }

    return rawDomain
        .replace(/^(http|https|ws|wss):\/\//, '')
        .split(':')[0]
        .split('/')[0];
};

let ringbackAudio: HTMLAudioElement | null = null;

const stopRingback = (): void => {
    if (!ringbackAudio) {
        return;
    }

    ringbackAudio.pause();
    ringbackAudio.currentTime = 0;
    ringbackAudio = null;
};

const startRingback = (): void => {
    if (ringbackAudio || typeof window === 'undefined') {
        return;
    }

    ringbackAudio = new Audio('/sounds/ring.mp3');
    ringbackAudio.loop = true;
    void ringbackAudio.play().catch(() => {
        // Autoplay can be blocked; the visual ringing state still updates.
    });
};

const resetCallState = () => {
    stopRingback();
    callState.inCall = false;
    callState.incomingCall = false;
    callState.session = null;
    callState.incomingSession = null;
    callState.remoteStream = null;
    callState.remoteNumber = '';
    callState.remoteName = '';
    callState.status = 'idle';

    callState.muted = false;
    callState.onHold = false;
    callState.direction = 'inbound';
    callState.startedAt = null;
};

/** Done with an ended call (saved or skipped): the next one, if any, comes up. */
const dismissLastCall = (id?: number) => {
    callState.endedCalls =
        id === undefined
            ? callState.endedCalls.slice(1)
            : callState.endedCalls.filter((call) => call.id !== id);
    callState.lastEndedCall = callState.endedCalls[0] ?? null;
};

let endedCallId = 0;

/** `ab12cd34ef_7002` (a PJSIP endpoint of the team) → `7002`; other numbers unchanged. */
export const internalExtension = (user: string): string =>
    user.match(/^[a-z0-9]+_(\d+)$/i)?.[1] ?? user;

const captureEndedCall = () => {
    if (!callState.remoteNumber) {
        return;
    }

    const endedAt = Date.now();
    const startedAt = callState.startedAt ?? endedAt;

    callState.endedCalls.push({
        id: ++endedCallId,
        caller: callState.remoteNumber,
        name: callState.remoteName,
        direction: callState.direction,
        startedAt,
        endedAt,
        duration: Math.max(0, Math.round((endedAt - startedAt) / 1000)),
    });
    callState.lastEndedCall = callState.endedCalls[0] ?? null;
};

const setupRemoteMedia = (session: any) => {
    session.stateChange.addListener((newState: SessionState) => {
        sipLog('[SIP] Session state:', newState);

        if (newState === SessionState.Establishing) {
            callState.status = 'connecting';
        }

        if (newState === SessionState.Established) {
            stopRingback();
            callState.inCall = true;
            callState.incomingCall = false;
            callState.status = 'active';
            callState.startedAt = callState.startedAt ?? Date.now();

            const peerConnection =
                session.sessionDescriptionHandler?.peerConnection;

            if (!peerConnection) {
                sipWarn('[SIP] No peer connection available.');
                return;
            }

            const mediaStream = new MediaStream();

            peerConnection
                .getReceivers()
                .forEach((receiver: RTCRtpReceiver) => {
                    if (receiver.track) {
                        mediaStream.addTrack(receiver.track);
                    }
                });

            sipLog('[SIP] Remote tracks:', mediaStream.getTracks().length);

            callState.remoteStream = mediaStream;
        }

        if (newState === SessionState.Terminated) {
            sipLog('[SIP] Session terminated');

            captureEndedCall();
            resetCallState();
        }
    });
};


const sipDebug = import.meta.env.DEV;
const sipLog = (...args: unknown[]) => {
    if (sipDebug) console.log(...args);
    if (typeof window === 'undefined') return;
    const parts = window.location.pathname.split('/').filter(Boolean);
    const slug = parts[0];
    if (!slug) return;
    const message = args.map((a) => {
        if (typeof a === 'string') return a;
        try { return JSON.stringify(a); } catch { return String(a); }
    }).join(' ').slice(0, 2000);
    void fetch(`/${encodeURIComponent(slug)}/telephony/sip-log`, {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-XSRF-TOKEN': decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/)?.[1] ?? '').replace(/\+/g, ' ')),
        },
        body: JSON.stringify({ level: 'info', message }),
        keepalive: true,
    }).catch(() => {});
};
const sipWarn = (...args: unknown[]) => { if (sipDebug) console.warn(...args); };
const sipError = (...args: unknown[]) => { if (sipDebug) console.error(...args); };
export function useWebRTC() {
    const initSip = (sipCredentials: SipCredentials) => {
        if (userAgent) {
            sipLog('[SIP] Already initialized, skipping.');
            return;
        }

        currentCredentials = sipCredentials;

        const username = sipCredentials.pjsip_name ?? sipCredentials.username;

        const cleanDomain = sanitizeDomain(
            sipCredentials.domain || sipCredentials.host,
        );

        const uriString = `sip:${username}@${cleanDomain}`;

        const uri = UserAgent.makeURI(uriString);

        if (!uri) {
            sipError('[SIP] Invalid SIP URI:', uriString);

            return;
        }

        // Prefer the full WebSocket URL from config (use wss:// behind HTTPS).
        const websocketServer =
            sipCredentials.wsServer || `ws://${cleanDomain}:8088/ws`;

        sipLog('[SIP] Connecting to:', websocketServer);

        sipLog('[SIP] SIP URI:', uriString);

        userAgent = new UserAgent({
            uri,

            authorizationUsername: username,
            authorizationPassword: sipCredentials.password,

            transportOptions: {
                server: websocketServer,
                connectionTimeout: 10,
            },

            sessionDescriptionHandlerFactoryOptions: {
                iceGatheringTimeout: Number(import.meta.env.VITE_ICE_GATHERING_TIMEOUT ?? 300),
                peerConnectionConfiguration: {
                    // STUN/TURN come from config/asterisk.php (ASTERISK_STUN_URL, ASTERISK_TURN_*).
                    iceServers: (sipCredentials.iceServers && sipCredentials.iceServers.length > 0)
                        ? sipCredentials.iceServers
                        : [
                            ...(import.meta.env.VITE_STUN_URL ? [{ urls: String(import.meta.env.VITE_STUN_URL) }] : []),
                            ...(import.meta.env.VITE_TURN_URL && import.meta.env.VITE_TURN_USERNAME && import.meta.env.VITE_TURN_CREDENTIAL ? [{
                                urls: String(import.meta.env.VITE_TURN_URL),
                                username: String(import.meta.env.VITE_TURN_USERNAME),
                                credential: String(import.meta.env.VITE_TURN_CREDENTIAL),
                            }] : []),
                        ],
                },
            },
        });

        userAgent.delegate = {
            onInvite(invitation: Invitation) {
                sipLog('[SIP] Incoming call');

                callState.incomingSession = invitation;

                callState.session = invitation;

                callState.incomingCall = true;

                callState.inCall = false;

                callState.status = 'ringing';
                callState.startedAt = callState.startedAt ?? Date.now();

                try {
                    const remoteIdentity = invitation.remoteIdentity;

                    callState.remoteName = remoteIdentity?.displayName || '';

                    // A colleague calls from their endpoint `{team key}_{extension}`:
                    // keep the extension, as when you dial them.
                    callState.remoteNumber = internalExtension(
                        remoteIdentity?.uri?.user || '',
                    );
                    callState.direction = 'inbound';

                    sipLog('[SIP] Caller:', {
                        name: callState.remoteName,
                        number: callState.remoteNumber,
                    });
                } catch (error) {
                    console.warn(
                        '[SIP] Unable to read caller identity:',
                        error,
                    );
                }

                setupRemoteMedia(invitation);
            },
        };

        callState.status = 'registering';

        userAgent
            .start()
            .then(async () => {
                if (!userAgent) {
                    return;
                }

                registerer = new Registerer(userAgent);

                // Follow the real registration state (expiry, network loss, server
                // reject): queue presence is driven by callState.registered.
                registerer.stateChange.addListener((state) => {
                    callState.registered = state === RegistererState.Registered;

                    if (!callState.inCall && !callState.incomingCall) {
                        callState.status = callState.registered
                            ? 'registered'
                            : 'idle';
                    }
                });

                await registerer.register();

                sipLog('[SIP] REGISTER sent for', username);
            })
            .catch((error) => {
                sipError('[SIP] Failed to start/register:', error);

                callState.registered = false;

                callState.status = 'idle';
            });
    };

    const makeCall = async (targetExtension: string) => {
        if (!userAgent) {
            sipError('[SIP] UserAgent is not initialized.');

            return;
        }

        if (!targetExtension) {
            return;
        }

        if (
            callState.session &&
            callState.status !== 'idle' &&
            callState.status !== 'ended'
        ) {
            sipWarn('[SIP] A call is already in progress.');

            return;
        }

        const cleanDomain = sanitizeDomain(
            currentCredentials?.domain || currentCredentials?.host,
        );

        const targetString = `sip:${targetExtension}@${cleanDomain}`;

        const target = UserAgent.makeURI(targetString);

        if (!target) {
            sipError('[SIP] Invalid target URI:', targetString);

            return;
        }

        const session = new Inviter(userAgent, target);

        callState.session = session;

        callState.incomingCall = false;

        callState.inCall = false;

        callState.remoteNumber = targetExtension;
        callState.direction = 'outbound';
        callState.status = 'calling';
        callState.startedAt = callState.startedAt ?? Date.now();

        setupRemoteMedia(session);

        try {
            await session.invite({
                requestDelegate: {
                    onProgress: (response) => {
                        const code = response.message.statusCode ?? 0;

                        if (code >= 180 && code < 200 && callState.status !== 'active') {
                            callState.status = 'ringing';
                            startRingback();
                        }
                    },
                    onAccept: () => {
                        stopRingback();
                    },
                    onReject: (response) => {
                        stopRingback();
                        callState.callFailure = {
                            code: response.message.statusCode ?? 0,
                            at: Date.now(),
                        };
                    },
                },
            });
        } catch (error) {
            sipError('[SIP] INVITE failed:', error);

            resetCallState();
        }
    };

    const answerCall = async () => {
        const session = callState.incomingSession;

        if (!session) {
            sipWarn('[SIP] No incoming call to answer.');

            return;
        }

        callState.status = 'connecting';

        try {
            await session.accept();
        } catch (error) {
            sipError('[SIP] Failed to answer call:', error);

            resetCallState();
        }
    };

    const rejectCall = async () => {
        const session = callState.incomingSession;

        if (!session) {
            return;
        }

        try {
            await session.reject();
        } catch (error) {
            sipError('[SIP] Failed to reject call:', error);

            resetCallState();
        }
    };

    const sendDTMF = async (digit: string) => {
        const session = callState.session;

        if (!session) {
            return;
        }

        if (session.state !== SessionState.Established) {
            sipWarn('[SIP] Cannot send DTMF before call is established.');
            return;
        }

        try {
            const handler = session.sessionDescriptionHandler;

            if (handler && typeof handler.sendDtmf === 'function') {
                await handler.sendDtmf(digit);

                sipLog('[SIP] DTMF:', digit);
            } else {
                sipWarn('[SIP] DTMF is not supported.');
            }
        } catch (error) {
            sipError('[SIP] DTMF error:', error);
        }
    };

    const hangup = async () => {
        const session = callState.session;

        if (!session) {
            return;
        }

        try {
            if (
                session instanceof Invitation &&
                session.state === SessionState.Initial
            ) {
                // Still ringing: decline instead of dispose().
                await session.reject();
            } else if (session.state === SessionState.Established) {
                await session.bye();
            } else if (
                session.state === SessionState.Initial ||
                session.state === SessionState.Establishing
            ) {
                await session.cancel();
            } else {
                session.dispose();
            }
        } catch (error) {
            sipError('[SIP] Hangup error:', error);

            resetCallState();
        }
    };

    const disconnect = async () => {
        try {
            if (registerer) {
                await registerer.unregister();
            }

            if (userAgent) {
                await userAgent.stop();
            }
        } catch (error) {
            sipError('[SIP] Disconnect error:', error);
        }

        userAgent = null;
        registerer = null;
        currentCredentials = null;

        callState.registered = false;

        resetCallState();
    };

    const toggleMute = () => {
        const session = callState.session;

        if (!session) {
            sipWarn('[SIP] No active session to mute.');
            return;
        }

        if (session.state !== SessionState.Established) {
            sipWarn('[SIP] Cannot mute before call is established.');
            return;
        }

        const peerConnection =
            session.sessionDescriptionHandler?.peerConnection;

        if (!peerConnection) {
            sipWarn('[SIP] No peer connection available.');
            return;
        }

        const newMutedState = !callState.muted;

        peerConnection.getSenders().forEach((sender: RTCRtpSender) => {
            if (sender.track?.kind === 'audio') {
                sender.track.enabled = !newMutedState;
            }
        });

        callState.muted = newMutedState;

        sipLog('[SIP] Microphone:', callState.muted ? 'muted' : 'unmuted');
    };

    const toggleHold = async () => {
        const session = callState.session;

        if (!session) {
            sipWarn('[SIP] No active session to hold.');
            return;
        }

        if (session.state !== SessionState.Established) {
            sipWarn('[SIP] Cannot hold before call is established.');
            return;
        }

        try {
            const newHoldState = !callState.onHold;

            console.log(
                '[SIP] Changing hold state:',
                newHoldState ? 'hold' : 'resume',
            );

            await session.invite({
                sessionDescriptionHandlerOptions: {
                    hold: newHoldState,
                },
            });

            callState.onHold = newHoldState;

            sipLog('[SIP] Call:', newHoldState ? 'en attente' : 'resumed');
        } catch (error) {
            sipError('[SIP] Failed to change hold state:', error);
        }
    };

    return {
        callState,
        availability,

        initSip,
        makeCall,
        answerCall,
        rejectCall,
        hangup,
        sendDTMF,
        toggleMute,
        toggleHold,
        disconnect,
        dismissLastCall,
    };
}
