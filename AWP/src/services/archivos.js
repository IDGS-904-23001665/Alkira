export async function obtenerBlobDocumento(urlEndpoint) {
  const token = localStorage.getItem('token') || sessionStorage.getItem('token')

  const respuesta = await fetch(urlEndpoint, {
    method: 'GET',
    credentials: 'include',
    headers: token ? { Authorization: `Bearer ${token}` } : {}
  })

  const contentType = respuesta.headers.get('content-type') || ''

  if (!respuesta.ok || contentType.includes('application/json')) {
    let mensaje = 'No se pudo cargar el archivo. Es posible que no exista en el servidor.'
    try {
      const json = await respuesta.json()
      mensaje = json.mensaje || json.error || json.message || mensaje
    } catch {
      // Mantiene el mensaje por defecto
    }
    throw new Error(mensaje)
  }

  const blob = await respuesta.blob()
  return URL.createObjectURL(blob)
}

export async function abrirArchivoComprobante(urlEndpoint, nombreSugerido = 'comprobante') {
  const blobUrl = await obtenerBlobDocumento(urlEndpoint)
  const nuevaPestana = window.open(blobUrl, '_blank', 'noopener,noreferrer')

  if (!nuevaPestana) {
    const link = document.createElement('a')
    link.href = blobUrl
    link.download = nombreSugerido
    document.body.appendChild(link)
    link.click()
    link.remove()
  }

  setTimeout(() => URL.revokeObjectURL(blobUrl), 60000)
}