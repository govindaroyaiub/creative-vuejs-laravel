/**
 * The project + round a person last looked at in the viewer (Show2 / Review),
 * per preview, in this browser only. The Update page opens on it, so editing
 * picks up where viewing left off, without the viewer writing shared state
 * (one viewer's clicks must never change what others see).
 */
export interface ViewerSelection {
  project: number
  round?: number | undefined
}

const key = (previewId: number | string) => `preview-selection:${previewId}`

export function saveViewerSelection(previewId: number | string, sel: ViewerSelection): void {
  try {
    localStorage.setItem(key(previewId), JSON.stringify(sel))
  } catch {
    /* storage blocked */
  }
}

export function loadViewerSelection(previewId: number | string): ViewerSelection | null {
  try {
    const raw = JSON.parse(localStorage.getItem(key(previewId)) || 'null')
    return raw && Number(raw.project) ? { project: Number(raw.project), round: Number(raw.round) || undefined } : null
  } catch {
    return null
  }
}

/** ?project=&round= from the current URL, if present. */
export function urlSelection(): ViewerSelection | null {
  const q = new URLSearchParams(window.location.search)
  const project = Number(q.get('project'))
  return project ? { project, round: Number(q.get('round')) || undefined } : null
}
