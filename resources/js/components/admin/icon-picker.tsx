import { SERVICE_ICONS } from '@/components/site/service-icons';
import { cn } from '@/lib/utils';
import { type ServiceIconName } from '@/types/site';

/** Radio group of the icons a service may use. */
export function IconPicker({
    value,
    onChange,
    icons,
}: {
    value: ServiceIconName;
    onChange: (icon: ServiceIconName) => void;
    icons: ServiceIconName[];
}) {
    return (
        <div role="radiogroup" aria-label="Icon" className="flex flex-wrap gap-2">
            {icons.map((name) => {
                const Icon = SERVICE_ICONS[name];
                const selected = name === value;

                return (
                    <button
                        key={name}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        aria-label={name.replace(/-/g, ' ')}
                        onClick={() => onChange(name)}
                        className={cn(
                            'focus-visible:ring-teal flex size-11 items-center justify-center rounded-2xl transition-colors focus-visible:ring-2 focus-visible:ring-offset-2 focus-visible:outline-none',
                            selected ? 'bg-teal-deep text-white' : 'bg-mint text-teal-deep hover:bg-mint/70',
                        )}
                    >
                        <Icon className="size-5" strokeWidth={1.75} />
                    </button>
                );
            })}
        </div>
    );
}
