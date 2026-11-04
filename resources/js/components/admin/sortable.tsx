import { closestCenter, DndContext, KeyboardSensor, PointerSensor, useSensor, useSensors, type DragEndEvent } from '@dnd-kit/core';
import { arrayMove, SortableContext, sortableKeyboardCoordinates, useSortable, verticalListSortingStrategy } from '@dnd-kit/sortable';
import { CSS } from '@dnd-kit/utilities';
import { GripVertical } from 'lucide-react';
import { useRef, type HTMLAttributes, type ReactNode } from 'react';

export type DragHandleProps = HTMLAttributes<HTMLButtonElement>;

type IdState = { ids: number[]; next: number };

function syncIds(state: IdState, length: number): number[] {
    while (state.ids.length < length) state.ids.push(state.next++);
    state.ids.length = length;

    return state.ids;
}

/**
 * Stable keys for a list of plain values (strings, item objects without ids),
 * so dragging and removing rows don't confuse dnd-kit. Call `reorder`/`remove`
 * alongside the matching change to the values.
 */
export function useStableIds(length: number) {
    const state = useRef<IdState>({ ids: [], next: 0 });

    return {
        ids: syncIds(state.current, length),
        reorder: (order: number[]) => {
            state.current.ids = [...order];
        },
        remove: (index: number) => {
            state.current.ids.splice(index, 1);
        },
    };
}

export function DragHandle(props: DragHandleProps) {
    return (
        <button
            type="button"
            aria-label="Drag to reorder"
            className="text-ink-soft hover:text-teal-deep focus-visible:ring-teal shrink-0 cursor-grab touch-none rounded p-1 focus-visible:ring-2 focus-visible:outline-none active:cursor-grabbing"
            {...props}
        >
            <GripVertical className="size-4" />
        </button>
    );
}

function SortableRow({ id, className, children }: { id: number | string; className?: string; children: (handle: DragHandleProps) => ReactNode }) {
    const { attributes, listeners, setNodeRef, transform, transition, isDragging } = useSortable({ id });

    return (
        <li
            ref={setNodeRef}
            style={{ transform: CSS.Transform.toString(transform), transition }}
            className={isDragging ? `relative z-10 opacity-90 shadow-lg ${className ?? ''}` : className}
        >
            {children({ ...attributes, ...listeners })}
        </li>
    );
}

/** Drag (or keyboard: space, arrows, space) to reorder; reports the new id order. */
export function SortableList<T extends { id: number | string }>({
    items,
    onReorder,
    renderItem,
    className,
    itemClassName,
}: {
    items: T[];
    onReorder: (ids: T['id'][]) => void;
    renderItem: (item: T, handle: DragHandleProps, index: number) => ReactNode;
    className?: string;
    itemClassName?: string;
}) {
    const sensors = useSensors(
        useSensor(PointerSensor, { activationConstraint: { distance: 4 } }),
        useSensor(KeyboardSensor, { coordinateGetter: sortableKeyboardCoordinates }),
    );

    const onDragEnd = ({ active, over }: DragEndEvent) => {
        if (!over || active.id === over.id) return;
        const ids = items.map((item) => item.id);
        onReorder(arrayMove(ids, ids.indexOf(active.id as T['id']), ids.indexOf(over.id as T['id'])));
    };

    return (
        <DndContext sensors={sensors} collisionDetection={closestCenter} onDragEnd={onDragEnd}>
            <SortableContext items={items.map((item) => item.id)} strategy={verticalListSortingStrategy}>
                <ul className={className}>
                    {items.map((item, index) => (
                        <SortableRow key={item.id} id={item.id} className={itemClassName}>
                            {(handle) => renderItem(item, handle, index)}
                        </SortableRow>
                    ))}
                </ul>
            </SortableContext>
        </DndContext>
    );
}
