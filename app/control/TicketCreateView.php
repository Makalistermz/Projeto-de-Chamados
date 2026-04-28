<?php
use Adianti\Control\TPage;
use Adianti\Wrapper\BootstrapFormBuilder;
use Adianti\Widget\Form\TEntry;
use Adianti\Widget\Form\TText;
use Adianti\Widget\Form\TButton;
use Adianti\Widget\Dialog\TMessage;
use Adianti\Control\TAction;
use Adianti\Database\TTransaction;
use Adianti\Registry\TSession;
use Adianti\Widget\Util\TXMLBreadCrumb;

class TicketCreateView extends TPage
{
    const PREF_TICKET_STEPS = 'ticket_followup_ticket_steps';
    const PREF_CURRENT = 'ticket_followup_current';

    private const ITENS_PREDEFINIDOS = [
        'Notebook',
        'PC',
        'Nobreak',
        'Mouse',
        'Teclado',
        'Monitor',
        'Gabinete',
        'Fonte',
        'Memoria RAM',
        'SSD',
        'HD',
        'Processador',
        'Placa Mãe',
    ];

    private $nome;
    private $titulo;
    private $descricao;

    private function garantirCamposChamado($conexao)
    {
        $driver = $conexao->getAttribute(PDO::ATTR_DRIVER_NAME);

        if ($driver === 'mysql')
        {
            $colunas = $conexao->query("SHOW COLUMNS FROM chamados")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('nome_item', $colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN nome_item VARCHAR(255) NULL");
            }
            if (!in_array('quantidade_item', $colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN quantidade_item INT NOT NULL DEFAULT 1");
            }
        }
        else if ($driver === 'sqlite')
        {
            $colunas = $conexao->query("PRAGMA table_info(chamados)")->fetchAll(PDO::FETCH_ASSOC);
            $nomes_colunas = array_column($colunas, 'name');
            if (!in_array('nome_item', $nomes_colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN nome_item VARCHAR(255)");
            }
            if (!in_array('quantidade_item', $nomes_colunas))
            {
                $conexao->exec("ALTER TABLE chamados ADD COLUMN quantidade_item INTEGER NOT NULL DEFAULT 1");
            }
        }
    }

    private function baixarItemDoEstoque($nome_item, $quantidade = 1)
    {
        if ($nome_item === '' || $quantidade <= 0)
        {
            return;
        }

        try
        {
            TTransaction::open('estoque');

            $repositorio = new TRepository('estoque');
            $criterio = new TCriteria;
            $criterio->add(new TFilter('nome_item', '=', $nome_item));
            $criterio->setProperty('limit', 1);

            $itens = $repositorio->load($criterio);
            if (!$itens)
            {
                throw new Exception('Item não encontrado no estoque.');
            }

            $item = $itens[0];
            $estoque_atual = (int) ($item->stock ?? 0);
            if ($quantidade > $estoque_atual)
            {
                throw new Exception("Quantidade indisponível no estoque para {$nome_item}. Estoque atual: {$estoque_atual}.");
            }

            $item->stock = $estoque_atual - $quantidade;
            $item->total_saida = ((int) ($item->total_saida ?? 0)) + $quantidade;
            $item->store();

            TTransaction::close();
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

            throw $e;
        }
    }

    public function __construct()
    {
        parent::__construct();

        $this->add(new TXMLBreadCrumb('menu.xml', __CLASS__));
        $this->form = new BootstrapFormBuilder('form_ticket');
        $this->form->setFormTitle('Abrir Chamado');

        $nome = new TEntry('nome');
        $this->titulo = new TEntry('titulo');
        $this->descricao = new TText('descricao');
        $this->descricao->placeholder = 'Descreva o ocorrido, oque você estava fazendo durante o ocorrido e etc..';

        $usuario = TSession::getValue('username');
        $nome->setValue($usuario);
        $this->titulo->disableAutoComplete();
        $this->titulo->placeholder = 'Adicione um título ao chamado';

        $this->form->addFields(['Nome'], [$nome]);
        $this->form->addFields(['Titulo'], [$this->titulo]);
        $this->form->addFields(['Descrição'], [$this->descricao]);

        $button = new TButton('salvar');
        $button->setAction(new TAction([$this, 'onSave']), 'Abrir Chamado');

        $this->form->addFields([$button]);

        parent::add($this->form);
    }

    public function onSave($param)
    {
        try
        {
            $data = $this->form->getData();

            if (empty($data->nome) || empty($data->titulo) || empty($data->descricao))
            {
                $this->form->validate();
                new TMessage('error', 'Por favor, preencha todos os campos obrigatórios. <br>Nome, Título e Descrição são campos obrigatórios.');

                $this->titulo->style = ('border: 1px solid red;');
                $this->descricao->style = ('border: 1px solid red;');

                return;
            }

            if (false)
            {
                throw new Exception('Informe uma quantidade válida para o item.');
            }
            if (false)
            {
                $this->baixarItemDoEstoque($nome_item, $quantidade_item);
            }

            TTransaction::open('database');
            $this->garantirCamposChamado(TTransaction::get());

            $chamado = new chamados();
            $chamado->nome = $data->nome;
            $chamado->titulo = $data->titulo;
            $chamado->descricao = $data->descricao;
            $chamado->data_abertura = date('Y-m-d H:i:s');
            $chamado->store();
            $chamado_id = (int) $chamado->id;

            TTransaction::close();
            
            $this->registrarPassoInicialChamado($chamado_id, (string) ($data->nome ?? ''));

            new TMessage('info', 'Chamado aberto com sucesso!');
        }
        catch (Exception $e)
        {
            $conexao = TTransaction::get();
            if ($conexao && $conexao->inTransaction())
            {
                TTransaction::rollback();
            }
            new TMessage('error', 'Erro ao abrir chamado: ' . $e->getMessage());
        }
    }
    
    private function registrarPassoInicialChamado($chamado_id, $usuario)
    {
        if ($chamado_id <= 0)
        {
            return;
        }
        
        try
        {
            TTransaction::open('permission');
            
            $pref = SystemPreference::find(self::PREF_TICKET_STEPS);
            $mapa_passos = [];
            if ($pref && !empty($pref->value))
            {
                $decodificado = json_decode($pref->value, true);
                if (is_array($decodificado))
                {
                    $mapa_passos = $decodificado;
                }
            }
            
            $mapa_passos[$chamado_id] = 'Abertura';
            
            if (!$pref)
            {
                $pref = new SystemPreference;
                $pref->id = self::PREF_TICKET_STEPS;
            }
            $pref->value = json_encode($mapa_passos);
            $pref->store();
            
            $id_pref_atual = self::PREF_CURRENT . '_' . $this->sanitizarChavePreferencia($usuario);
            $pref_atual = SystemPreference::find($id_pref_atual);
            if (!$pref_atual)
            {
                $pref_atual = new SystemPreference;
                $pref_atual->id = $id_pref_atual;
            }
            $pref_atual->value = 'Abertura';
            $pref_atual->store();
            
            TTransaction::close();
        }
        catch (Exception $e)
        {
            if (TTransaction::get())
            {
                TTransaction::rollback();
            }

        }
    }
    
    private function sanitizarChavePreferencia($valor)
    {
        $valor = trim((string) $valor);
        if ($valor === '')
        {
            return 'global';
        }
        
        return preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', mb_strtolower($valor));
    }

}
?>
