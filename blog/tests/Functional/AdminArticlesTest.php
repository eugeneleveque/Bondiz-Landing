<?php

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Entity\Post;
use App\Entity\User;
use App\Tests\StrapiSimule;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Administration du blog : ajout d'une catégorie, et d'un article avec son
 * image (envoyée à Strapi, simulé ici).
 */
final class AdminArticlesTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $em;
    private StrapiSimule $strapi;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->disableReboot();
        // Comme un navigateur : la protection CSRF sans session vérifie l'origine.
        $this->client->setServerParameter('HTTP_ORIGIN', 'http://localhost');
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
        $this->strapi = static::getContainer()->get(StrapiSimule::class);

        $schema = new SchemaTool($this->em);
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        $schema->dropSchema($metadata);
        $schema->createSchema($metadata);

        $admin = (new User())->setEmail('admin@bondiz.fr')->setPseudo('admin')->setRoles(['ROLE_ADMIN'])->setPassword('x')->setIsVerified(true);
        $this->em->persist($admin);
        $this->em->flush();
        $this->client->loginUser($admin, 'main');
    }

    public function testAjouterUneCategorie(): void
    {
        $crawler = $this->client->request('GET', '/admin/category/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="Category"]')->form(['Category[name]' => 'Conseils']);
        $this->client->submit($form);

        self::assertResponseRedirects();
        $this->em->clear();
        self::assertSame(['Conseils'], array_map(fn (Category $c) => $c->getName(), $this->em->getRepository(Category::class)->findAll()));
    }

    public function testAjouterUnArticleAvecSonImage(): void
    {
        $categorie = (new Category())->setName('Conseils');
        $this->em->persist($categorie);
        $this->em->flush();

        $this->strapi->reponses['POST /api/partner-admin/media'] = new MockResponse(
            json_encode(['data' => ['url' => 'https://exemple.supabase.co/storage/v1/object/public/images/prod/angers.webp']]),
            ['http_code' => 201],
        );

        $image = sys_get_temp_dir().'/article-test.png';
        // PNG de 1 × 1 pixel (l'extension GD n'est pas installée).
        file_put_contents($image, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        $crawler = $this->client->request('GET', '/admin/post/new');
        self::assertResponseIsSuccessful();
        $form = $crawler->filter('form[name="Post"]')->form([
            'Post[title]' => 'Se faire des amis à Angers',
            'Post[excerpt]' => 'Nos conseils',
            'Post[content]' => '<p>Contenu</p>',
            'Post[category]' => (string) $categorie->getId(),
            'Post[readTime]' => '5',
        ]);
        $form['Post[imageFile]']->upload($image);
        $this->client->submit($form);

        $erreurs = $this->client->getCrawler()->filter('.invalid-feedback, .form-error-message, .alert-danger')->each(fn ($n) => trim($n->text()));
        self::assertResponseRedirects(null, null, 'Erreurs du formulaire : '.implode(' | ', $erreurs));

        $this->em->clear();
        $post = $this->em->getRepository(Post::class)->findOneBy([]);
        self::assertSame('https://exemple.supabase.co/storage/v1/object/public/images/prod/angers.webp', $post?->getImage());
        self::assertSame('POST', $this->strapi->requetes('POST')[0]['method']);
    }
}
