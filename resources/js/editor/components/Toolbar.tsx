import { useEffect, useRef, useState } from 'react';
import { BLOCK_GROUPS, type NodeType, type SaveState } from '../types';
import { nodeTypeLabel } from '../store';

const ICON_PATHS: Record<string, string[]> = {
    undo: ['M9 14 4 9l5-5', 'M4 9h9a6 6 0 0 1 0 12h-2'],
    redo: ['m15 14 5-5-5-5', 'M20 9h-9a6 6 0 0 0 0 12h2'],
    save: ['M5 3h12l3 3v15H4V3h1Z', 'M8 3v6h8V3', 'M8 21v-7h8v7'],
    upload: ['M12 16V4', 'm7 9 5-5 5 5', 'M4 16v4h16v-4'],
    eye: ['M2 12s4-6 10-6 10 6 10 6-4 6-10 6-10-6-10-6Z', 'M12 9a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z'],
    'eye-off': ['M4 4l16 16', 'M9.5 6.2A9.7 9.7 0 0 1 12 6c6 0 10 6 10 6a15 15 0 0 1-3 3.5', 'M6.5 7.8A15 15 0 0 0 2 12s4 6 10 6a9.6 9.6 0 0 0 3-.5'],
    lock: ['M6 11V8a6 6 0 0 1 12 0v3', 'M4 11h16v10H4z'],
    unlock: ['M8 11V8a4 4 0 0 1 8 0', 'M4 11h16v10H4z'],
    trash: ['M4 7h16', 'M9 7V4h6v3', 'M6 7l1 14h10l1-14'],
    plus: ['M12 5v14', 'M5 12h14'],
    copy: ['M9 9h11v11H9z', 'M5 15H4V4h11v1'],
    close: ['M6 6l12 12', 'M18 6 6 18'],
    panels: ['M3 4h18v16H3z', 'M9 4v16', 'M15 4v16'],
    check: ['m4 12 5 5L20 6'],
    alert: ['M12 3 2 21h20L12 3Z', 'M12 9v5', 'M12 17h.01'],
    search: ['M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14Z', 'm20 20-4-4'],
    external: ['M14 4h6v6', 'M20 4 12 12', 'M18 14v6H4V6h6'],
    chevron: ['m9 6 6 6-6 6'],
    grip: ['M9 6h.01M9 12h.01M9 18h.01M15 6h.01M15 12h.01M15 18h.01'],
};

export type IconName = keyof typeof ICON_PATHS;

export function Icon({ name, className }: { name: IconName; className?: string }) {
    return (
        <svg
            className={className}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.7}
            strokeLinecap="round"
            strokeLinejoin="round"
            aria-hidden="true"
        >
            {ICON_PATHS[name].map((path, index) => (
                <path key={index} d={path} />
            ))}
        </svg>
    );
}

export interface ToolbarProps {
    title: string;
    mode: 'sections' | 'canvas';
    saveState: SaveState;
    canUndo: boolean;
    canRedo: boolean;
    canEdit: boolean;
    showLayers: boolean;
    showInspector: boolean;
    onToggleLayers(): void;
    onToggleInspector(): void;
    onSetMode(mode: 'sections' | 'canvas'): void;
    onAddBlock(type: NodeType): void;
    onUndo(): void;
    onRedo(): void;
    onSave(): void;
}

export function Toolbar({
    title,
    mode,
    saveState,
    canUndo,
    canRedo,
    canEdit,
    showLayers,
    showInspector,
    onToggleLayers,
    onToggleInspector,
    onSetMode,
    onAddBlock,
    onUndo,
    onRedo,
    onSave,
}: ToolbarProps) {
    const [menuOpen, setMenuOpen] = useState(false);
    const buttonRef = useRef<HTMLButtonElement>(null);
    const menuRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (!menuOpen) {
            return;
        }
        menuRef.current?.querySelector<HTMLButtonElement>('button')?.focus();
        const closeOnOutside = (event: PointerEvent): void => {
            const target = event.target as Node;
            if (!menuRef.current?.contains(target) && !buttonRef.current?.contains(target)) {
                setMenuOpen(false);
            }
        };
        const closeOnEscape = (event: KeyboardEvent): void => {
            if (event.key === 'Escape') {
                setMenuOpen(false);
                buttonRef.current?.focus();
            }
        };
        document.addEventListener('pointerdown', closeOnOutside);
        document.addEventListener('keydown', closeOnEscape);

        return () => {
            document.removeEventListener('pointerdown', closeOnOutside);
            document.removeEventListener('keydown', closeOnEscape);
        };
    }, [menuOpen]);

    const insert = (type: NodeType): void => {
        onAddBlock(type);
        setMenuOpen(false);
        buttonRef.current?.focus();
    };

    return (
        <div className="ed-toolbar" role="toolbar" aria-label="Инструменты редактора">
            <div className="ed-toolbar__brand" aria-hidden="true">
                QR
            </div>
            <div className="ed-toolbar__title-wrap">
                <h1 className="ed-toolbar__title" title={title}>
                    {title}
                </h1>
                <span className="ed-toolbar__subtitle">Редактор страницы</span>
            </div>

            <div className="ed-toolbar__group" role="group" aria-label="Режим">
                <button type="button" className="ed-seg" aria-pressed={mode === 'sections'} disabled={!canEdit} onClick={() => onSetMode('sections')}>
                    Секции
                </button>
                <button type="button" className="ed-seg" aria-pressed={mode === 'canvas'} disabled={!canEdit} onClick={() => onSetMode('canvas')}>
                    Холст
                </button>
            </div>

            <div className="ed-toolbar__group ed-add">
                <button
                    type="button"
                    ref={buttonRef}
                    className="ed-btn ed-btn--primary"
                    aria-expanded={menuOpen}
                    aria-haspopup="true"
                    disabled={!canEdit}
                    onClick={() => setMenuOpen((open) => !open)}
                >
                    <Icon name="plus" />
                    Добавить блок
                </button>
                {menuOpen ? (
                    <div className="ed-add__menu" ref={menuRef} role="region" aria-label="Палитра блоков">
                        {BLOCK_GROUPS.map((group) => (
                            <section className="ed-add__group" key={group.label} aria-label={group.label}>
                                <h2 className="ed-add__group-title">{group.label}</h2>
                                <div className="ed-add__items">
                                    {group.types.map((type) => (
                                        <button type="button" className="ed-add__item" key={type} onClick={() => insert(type)}>
                                            <span className={`ed-type-dot ed-type-dot--${group.label.toLowerCase()}`} aria-hidden="true" />
                                            {nodeTypeLabel(type)}
                                        </button>
                                    ))}
                                </div>
                            </section>
                        ))}
                    </div>
                ) : null}
            </div>

            <div className="ed-toolbar__group" role="group" aria-label="История">
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Отменить (Ctrl+Z)" title="Отменить (Ctrl+Z)" disabled={!canUndo || !canEdit} onClick={onUndo}>
                    <Icon name="undo" />
                </button>
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Повторить (Ctrl+Shift+Z)" title="Повторить (Ctrl+Shift+Z)" disabled={!canRedo || !canEdit} onClick={onRedo}>
                    <Icon name="redo" />
                </button>
            </div>

            <div className="ed-toolbar__spacer" />

            <div className="ed-toolbar__group" role="group" aria-label="Панели">
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Панель слоёв" aria-pressed={showLayers} title="Панель слоёв" onClick={onToggleLayers}>
                    <Icon name="panels" />
                </button>
                <button type="button" className="ed-btn ed-btn--icon" aria-label="Инспектор" aria-pressed={showInspector} title="Инспектор" onClick={onToggleInspector}>
                    <Icon name="grip" />
                </button>
            </div>

            <button
                type="button"
                className={`ed-btn ed-btn--save ed-save--${saveState}`}
                disabled={!canEdit || saveState === 'saving'}
                onClick={onSave}
                title="Сохранить (Ctrl+S)"
            >
                <Icon name={saveState === 'saving' ? 'upload' : 'save'} />
                Сохранить
            </button>
        </div>
    );
}
