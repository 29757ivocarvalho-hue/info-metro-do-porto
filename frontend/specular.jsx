import { createRoot } from 'react-dom/client';
import { flushSync } from 'react-dom';
import SpecularButton from './react-bits/SpecularButton.jsx';

const slot = document.querySelector('[data-specular-slot]');
const fallback = slot?.querySelector('button');
const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
const canEnhance = () => !motion.matches && document.documentElement.dataset.motion !== 'off';

if (fallback && document.activeElement !== fallback && canEnhance()) {
    const root = createRoot(slot);
    const label = fallback.textContent.trim();
    flushSync(() => root.render(
        <SpecularButton size="sm" radius={11.2} tint="#ffffff" tintOpacity={0.06}
            lineColor="#0077c8" baseColor="#d4e3f0" intensity={0.52} idleIntensity={0.3}
            followMouse autoAnimate={false} className="portal-specular" data-open-guide="">
            {label}
        </SpecularButton>
    ));
    const restore = () => {
        if (canEnhance()) return;
        root.unmount();
        slot.append(fallback);
        motion.removeEventListener('change', restore);
        document.removeEventListener('metro-motion', restore);
    };
    motion.addEventListener('change', restore);
    document.addEventListener('metro-motion', restore);
}
