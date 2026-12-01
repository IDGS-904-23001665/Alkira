import QRCode from 'qrcode';
import jsQR from 'jsqr';

let password;
let hu05Presente;

// Se ejecuta contra la BD efímera de backend/pruebas/integracionHu05Hu10.php --web.
// No usar contra una base de trabajo ni proporcionar contraseñas reales.
function iniciar(rol = 'admin') {
  return cy.request({ method: 'POST', url: '/api/auth/login', log: false,
    body: { correo: `${rol}@alkira.test`, contrasena: password } });
}

function campo(texto, control = 'input') {
  return cy.contains('label', texto).find(control);
}

describe('HU05 y HU10 integradas sin móvil', () => {
  before(() => {
    cy.env(['TEST_BASE_URL', 'TEST_PASSWORD', 'HU05_PRESENT'], { log: false }).then((datos) => {
      expect(datos.TEST_BASE_URL, 'usar exclusivamente el entorno efímero').to.eq(Cypress.config('baseUrl'));
      password = datos.TEST_PASSWORD;
      hu05Presente = datos.HU05_PRESENT === true || datos.HU05_PRESENT === 'true';
    });
  });

  it('HU10: genera QR visible y completa entrada/salida con rechazo del tercer intento', () => {
    iniciar();
    cy.visit('/');
    cy.contains('nav button', 'Seguridad').click();
    cy.contains('button', 'Emitir pase QR').click();
    campo('Nombre completo del visitante').type('QA navegador visitante');
    cy.intercept('POST', '/api/accesos-qr').as('generar');
    cy.contains('button', 'Generar código QR').click();
    cy.wait('@generar').then(({ response }) => {
      const token = response.body.pase.tokenQr;
      cy.get('img[alt="Pase de acceso QR"]').should('have.attr', 'src').and('match', /^data:image\/png/);
      cy.get('[role=dialog]').find('button[aria-label=Cerrar]').click();
      cy.contains('button', 'Validar token QR').click();
      cy.get('[role=status]').should('contain', 'ENTRADA');
      campo('Token o código QR del visitante').type(token);
      cy.contains('button', 'Validar token QR').click();
      cy.get('[role=status]').should('contain', 'SALIDA');
      campo('Token o código QR del visitante').type(token);
      cy.contains('button', 'Validar token QR').click();
      cy.get('[role=status]').should('contain', 'RECHAZADO');
      cy.screenshot('hu10-ciclo-verificado');
    });
  });

  it('guardia inicia sesión desde formulario y solo tiene acceso a caseta', () => {
    cy.visit('/');
    cy.get('#correo').type('guardia@alkira.test');
    cy.get('#contrasena').type(password, { log: false });
    cy.contains('button', 'Ingresar').click();
    cy.contains('h1', 'Control de acceso QR').should('be.visible');
    cy.get('nav[aria-label="Navegación principal"] button').should('have.length', 1).and('contain', 'Seguridad');
    cy.contains('button', 'Emitir pase QR').should('not.be.visible');
    cy.request({ url: '/api/incidencias', failOnStatusCode: false }).its('status').should('eq', hu05Presente ? 403 : 404);
    cy.request({ method: 'POST', url: '/api/accesos-qr', body: {}, failOnStatusCode: false }).its('status').should('eq', 403);
  });

  // El modo headless no tiene cámara física confiable. Esta prueba valida
  // codificación QR -> imagen PNG -> decodificación jsQR -> API de caseta.
  // La lectura mediante webcam física se verifica aparte, manualmente.
  it('HU10: decodifica QR de imagen y registra entrada desde la caseta', () => {
    iniciar();
    cy.request('POST', '/api/accesos-qr', {
      idUsuarioAnfitrion: 3,
      nombreVisitante: 'QA decodificacion QR',
      horasVigencia: 2,
    }).then(({ body }) => {
      const tokenEsperado = body.pase.tokenQr;
      return QRCode.toDataURL(tokenEsperado, { width: 400, margin: 4 })
        .then((imagen) => ({ imagen, tokenEsperado }));
    }).then(({ imagen, tokenEsperado }) => {
      iniciar('guardia');
      cy.visit('/');

      cy.document().then((documento) => new Cypress.Promise((resolver, rechazar) => {
        const imagenQr = new documento.defaultView.Image();
        imagenQr.onload = () => {
          try {
            const lienzo = documento.createElement('canvas');
            lienzo.width = imagenQr.naturalWidth;
            lienzo.height = imagenQr.naturalHeight;
            const contexto = lienzo.getContext('2d', { willReadFrequently: true });
            if (!contexto) throw new Error('No se pudo crear el contexto 2D.');
            contexto.drawImage(imagenQr, 0, 0);
            const pixeles = contexto.getImageData(0, 0, lienzo.width, lienzo.height);
            const lectura = jsQR(pixeles.data, pixeles.width, pixeles.height);
            if (!lectura?.data) throw new Error('jsQR no pudo decodificar la imagen PNG.');
            resolver(lectura.data);
          } catch (error) {
            rechazar(error);
          }
        };
        imagenQr.onerror = () => rechazar(new Error('No se pudo cargar la imagen QR sintética.'));
        imagenQr.src = imagen;
      })).then((tokenLeido) => {
        expect(tokenLeido, 'token decodificado por jsQR').to.eq(tokenEsperado);
        campo('Token o código QR del visitante').type(tokenLeido);
        cy.contains('button', 'Validar token QR').click();
        cy.get('[role=status]').should('contain', 'ENTRADA');
        cy.screenshot('hu10-qr-decodificado-entrada-verificada');
      });
    });
  });
});
